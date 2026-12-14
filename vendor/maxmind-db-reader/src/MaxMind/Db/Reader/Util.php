<?php

/*
 * Modified by Country & ASN Block on 2026-12-09 (Apache License 2.0, section 4(b)):
 * the namespace was changed from MaxMind\Db to Casnb\Vendor\MaxMind\Db
 * so this copy cannot clash with other plugins that bundle the same library.
 * No other change. Original: https://github.com/maxmind/MaxMind-DB-Reader-php
 * Copyright (c) MaxMind, Inc. Licensed under the Apache License, Version 2.0.
 */

declare(strict_types=1);

namespace Casnb\Vendor\MaxMind\Db\Reader;

/**
 * @final
 */
class Util
{
    /**
     * @param resource    $stream
     * @param int<0, max> $numberOfBytes
     *
     * @throws InvalidDatabaseException if the bytes cannot be read
     */
    public static function read($stream, int $offset, int $numberOfBytes): string
    {
        if ($numberOfBytes === 0) {
            return '';
        }
        if (fseek($stream, $offset) === 0) {
            $value = fread($stream, $numberOfBytes);

            // Check that the number of bytes read is the number asked for.
            if ($value !== false && \strlen($value) === $numberOfBytes) {
                return $value;
            }
        }

        throw new InvalidDatabaseException(
            'The MaxMind DB file contains bad data'
        );
    }
}
