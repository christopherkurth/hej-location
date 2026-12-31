<?php
/**
 * PHPStan stubs for the optional integration with HEJ Microblog.
 *
 * Symbols only, never executed: HEJ Microblog is no dependency.
 *
 * @package HejChris\HejLocation
 */

/**
 * Stored location data of an image (HEJ Microblog 1.0.0-beta.2 and later).
 *
 * @param int $attachment_id Attachment ID.
 * @return array<string, mixed>|null
 */
function hej_microblog_get_attachment_gps( int $attachment_id ): ?array {}

/**
 * Stored location data of an image (HEJ Microblog up to 1.0.0-beta.1).
 *
 * @param int $attachment_id Attachment ID.
 * @return array<string, mixed>|null
 */
function hej_micro_get_attachment_gps( int $attachment_id ): ?array {}
