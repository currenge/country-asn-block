<?php
/**
 * MMDB search-tree walker (PLAN §5).
 *
 * The MaxMind reader can only answer "what is the record for this IP". To
 * write server rules we need the opposite: "every network whose record
 * matches". This class walks the binary search tree described in the MaxMind
 * DB format specification (https://maxmind.github.io/MaxMind-DB/) and returns
 * the matching networks as merged [start, end] ranges.
 *
 * Performance notes:
 * - The search tree is loaded into memory once (about 7-12 MB for the free
 *   databases) instead of seeking for every node.
 * - Many networks share the same data record, so the match decision is cached
 *   per data pointer: each record is decoded once.
 * - When both children of a node are entirely matched, the parent prefix is
 *   emitted instead (aggregation happens during the walk).
 *
 * @package Casnb
 */

namespace Casnb;

use Casnb\Vendor\MaxMind\Db\Reader;
use Casnb\Vendor\MaxMind\Db\Reader\Decoder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tree walker.
 */
final class Mmdb_Walker {

	/**
	 * Search tree bytes.
	 *
	 * @var string
	 */
	private $tree;

	/**
	 * Number of nodes.
	 *
	 * @var int
	 */
	private $node_count;

	/**
	 * Record size in bits (24, 28 or 32).
	 *
	 * @var int
	 */
	private $record_size;

	/**
	 * Bytes per node.
	 *
	 * @var int
	 */
	private $node_bytes;

	/**
	 * Absolute offset of the data section minus pointer base.
	 *
	 * @var int
	 */
	private $tree_size;

	/**
	 * Data section decoder.
	 *
	 * @var Decoder
	 */
	private $decoder;

	/**
	 * File handle used by the decoder.
	 *
	 * @var resource
	 */
	private $handle;

	/**
	 * Node where IPv4 addresses start (::/96 in an IPv6 tree).
	 *
	 * @var int
	 */
	private $ipv4_start = 0;

	/**
	 * IP version of the tree (4 or 6).
	 *
	 * @var int
	 */
	private $ip_version;

	/**
	 * Match callback: fn(array $record): bool.
	 *
	 * @var callable
	 */
	private $matcher;

	/**
	 * Decision cache per data pointer.
	 *
	 * @var array<int,bool>
	 */
	private $cache = array();

	/**
	 * Collected ranges of the current walk.
	 *
	 * @var array<int,array{0:string,1:string}>
	 */
	private $ranges = array();

	/**
	 * Open a database.
	 *
	 * @param string $path MMDB file.
	 * @throws \RuntimeException When the file cannot be read.
	 */
	public function __construct( $path ) {
		$reader = new Reader( $path );
		$meta   = $reader->metadata();
		$reader->close();
		$this->node_count  = (int) $meta->nodeCount; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- property names of the MaxMind reader library.
		$this->record_size = (int) $meta->recordSize; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- property names of the MaxMind reader library.
		$this->node_bytes  = (int) $meta->nodeByteSize; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- property names of the MaxMind reader library.
		$this->tree_size   = (int) $meta->searchTreeSize; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- property names of the MaxMind reader library.
		$this->ip_version  = (int) $meta->ipVersion; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- property names of the MaxMind reader library.

		$this->tree = (string) file_get_contents( $path, false, null, 0, $this->tree_size ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local database file.
		if ( strlen( $this->tree ) !== $this->tree_size ) {
			throw new \RuntimeException( 'Could not read the search tree.' );
		}
		$this->handle  = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- the decoder needs a stream.
		$this->decoder = new Decoder( $this->handle, $this->tree_size + 16 );

		if ( 6 === $this->ip_version ) {
			$node = 0;
			for ( $i = 0; $i < 96 && $node < $this->node_count; $i++ ) {
				$node = $this->record( $node, 0 );
			}
			$this->ipv4_start = $node;
		}
	}

	/**
	 * Release the file handle.
	 */
	public function __destruct() {
		if ( is_resource( $this->handle ) ) {
			fclose( $this->handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
	}

	/**
	 * Collect every network whose record satisfies $matcher.
	 *
	 * @param callable $matcher fn(array $record): bool.
	 * @return array{v4:array<int,array{0:string,1:string}>,v6:array<int,array{0:string,1:string}>}
	 */
	public function collect( callable $matcher ) {
		$this->matcher = $matcher;
		$this->cache   = array();

		// IPv4 part.
		$this->ranges = array();
		if ( 4 === $this->ip_version ) {
			$this->walk( 0, 0, str_repeat( "\0", 4 ), 32 );
		} elseif ( $this->ipv4_start < $this->node_count ) {
			$this->walk( $this->ipv4_start, 0, str_repeat( "\0", 4 ), 32 );
		} else {
			$this->emit_value( $this->ipv4_start, str_repeat( "\0", 4 ), 0 );
		}
		$v4 = Ip_Utils::merge_ranges( $this->ranges );

		// IPv6 part (skips the IPv4 subtree and its aliases, which point to the same node).
		$this->ranges = array();
		if ( 6 === $this->ip_version ) {
			$this->walk( 0, 0, str_repeat( "\0", 16 ), 128 );
		}
		$v6 = Ip_Utils::merge_ranges( $this->ranges );

		$this->ranges = array();
		return array(
			'v4' => $v4,
			'v6' => $v6,
		);
	}

	/**
	 * Recursive depth-first walk. Returns true when the whole subtree matched
	 * (nothing was emitted yet, the caller emits the larger prefix).
	 *
	 * @param int    $node   Node number.
	 * @param int    $depth  Bits consumed.
	 * @param string $prefix Packed network address so far.
	 * @param int    $bits   Address width (32 or 128).
	 * @return bool
	 */
	private function walk( $node, $depth, $prefix, $bits ) {
		if ( 128 === $bits && $node === $this->ipv4_start && $depth > 0 ) {
			return false; // IPv4 space and its IPv6 aliases are handled separately.
		}
		$full = array();
		for ( $bit = 0; $bit < 2; $bit++ ) {
			$child_prefix = $prefix;
			if ( 1 === $bit ) {
				$byte                  = intdiv( $depth, 8 );
				$child_prefix[ $byte ] = chr( ord( $child_prefix[ $byte ] ) | ( 0x80 >> ( $depth % 8 ) ) );
			}
			$value = $this->record( $node, $bit );
			if ( $value < $this->node_count && $depth + 1 < $bits ) {
				$full[ $bit ] = $this->walk( $value, $depth + 1, $child_prefix, $bits );
			} else {
				$full[ $bit ] = $this->value_matches( $value );
			}
			$full[ $bit ] = array( $full[ $bit ], $child_prefix );
		}
		if ( $full[0][0] && $full[1][0] ) {
			return true;
		}
		foreach ( $full as $child ) {
			if ( $child[0] ) {
				$this->ranges[] = array( $child[1], Ip_Utils::broadcast( $child[1], $depth + 1 ) );
			}
		}
		return false;
	}

	/**
	 * Emit helper for a tree whose IPv4 root is itself a leaf.
	 *
	 * @param int    $value  Record value.
	 * @param string $prefix Prefix.
	 * @param int    $depth  Depth.
	 * @return void
	 */
	private function emit_value( $value, $prefix, $depth ) {
		if ( $this->value_matches( $value ) ) {
			$this->ranges[] = array( $prefix, Ip_Utils::broadcast( $prefix, $depth ) );
		}
	}

	/**
	 * Does a leaf value (empty or data pointer) match?
	 *
	 * @param int $value Record value.
	 * @return bool
	 */
	private function value_matches( $value ) {
		if ( $value <= $this->node_count ) {
			return false; // Empty (== node_count) or an unexpected node at max depth.
		}
		if ( ! array_key_exists( $value, $this->cache ) ) {
			$offset = $value - $this->node_count + $this->tree_size;
			try {
				list( $record ) = $this->decoder->decode( $offset );
			} catch ( \Throwable $e ) {
				$record = null;
			}
			$this->cache[ $value ] = is_array( $record ) && (bool) call_user_func( $this->matcher, $record );
		}
		return $this->cache[ $value ];
	}

	/**
	 * Read the left (0) or right (1) record of a node.
	 *
	 * @param int $node  Node number.
	 * @param int $index 0 or 1.
	 * @return int
	 * @throws \RuntimeException On an unsupported record size.
	 */
	private function record( $node, $index ) {
		$base = $node * $this->node_bytes;
		$t    = $this->tree;
		switch ( $this->record_size ) {
			case 24:
				$o = $base + 3 * $index;
				return ( ord( $t[ $o ] ) << 16 ) | ( ord( $t[ $o + 1 ] ) << 8 ) | ord( $t[ $o + 2 ] );
			case 28:
				if ( 0 === $index ) {
					return ( ( ord( $t[ $base + 3 ] ) & 0xF0 ) << 20 ) | ( ord( $t[ $base ] ) << 16 ) | ( ord( $t[ $base + 1 ] ) << 8 ) | ord( $t[ $base + 2 ] );
				}
				return ( ( ord( $t[ $base + 3 ] ) & 0x0F ) << 24 ) | ( ord( $t[ $base + 4 ] ) << 16 ) | ( ord( $t[ $base + 5 ] ) << 8 ) | ord( $t[ $base + 6 ] );
			case 32:
				$o = $base + 4 * $index;
				return ( ord( $t[ $o ] ) << 24 ) | ( ord( $t[ $o + 1 ] ) << 16 ) | ( ord( $t[ $o + 2 ] ) << 8 ) | ord( $t[ $o + 3 ] );
		}
		throw new \RuntimeException( 'Unsupported record size ' . (int) $this->record_size );
	}
}
