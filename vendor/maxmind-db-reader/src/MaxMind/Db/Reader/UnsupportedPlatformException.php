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
 * The platform cannot decode a database value or offset.
 *
 * @final
 */
// phpcs:ignore PSR2.Classes.ClassDeclaration, Squiz.WhiteSpace.ScopeClosingBrace.ContentBefore
class UnsupportedPlatformException extends \RuntimeException {}
