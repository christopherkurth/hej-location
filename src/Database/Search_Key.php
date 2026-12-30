<?php
/**
 * Search key normalization.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a place name or a query into the form stored in search_key.
 */
final class Search_Key {

	/**
	 * Lower case, without accents.
	 *
	 * The locale is fixed: remove_accents() turns "ü" into "ue" for German
	 * locales, and the tables are shared by sites with different languages.
	 * Index and query must always be normalized the same way.
	 *
	 * @param string $text Name or query.
	 * @return string
	 */
	public static function make( string $text ): string {
		$text = remove_accents( mb_strtolower( trim( $text ), 'UTF-8' ), 'en_US' );

		// Collapse whitespace so "Frankfurt  am Main" matches as typed.
		return (string) preg_replace( '/\s+/u', ' ', $text );
	}
}
