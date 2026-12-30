<?php
/**
 * Checks the order of the place search against known cases.
 *
 * Needs the full place database (cities500). Run on a site with:
 * wp eval-file tests/search-ranking.php --use-include
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

use HejChris\HejLocation\Places\Providers;

defined( 'ABSPATH' ) || exit;

// Query, language, expected first hit: name and country code.
$hejlocation_cases = array(
	array( 'Rom', 'en', 'Rome', 'IT' ),
	array( 'Rom', 'de', 'Rom', 'IT' ),
	array( 'Mün', 'de', 'München', 'DE' ),
	array( 'Ber', 'de', 'Berlin', 'DE' ),
	array( 'Ber', 'en', 'Berlin', 'DE' ),
	array( 'Paris', 'de', 'Paris', 'FR' ),
	array( 'Paris', 'en', 'Paris', 'FR' ),
	array( 'Jena', 'de', 'Jena', 'DE' ),
);

$hejlocation_failed = 0;

foreach ( $hejlocation_cases as list( $hejlocation_query, $hejlocation_lang, $hejlocation_name, $hejlocation_country ) ) {
	$hejlocation_first = Providers::active()->search( $hejlocation_query, $hejlocation_lang, 10 )[0] ?? null;
	$hejlocation_ok    = null !== $hejlocation_first && $hejlocation_name === $hejlocation_first->name && $hejlocation_country === $hejlocation_first->country_code;

	if ( ! $hejlocation_ok ) {
		++$hejlocation_failed;
	}

	WP_CLI::log(
		sprintf(
			'%s "%s" (%s) → %s',
			$hejlocation_ok ? 'OK  ' : 'FAIL',
			$hejlocation_query,
			$hejlocation_lang,
			null === $hejlocation_first ? '–' : $hejlocation_first->name . ', ' . $hejlocation_first->country_code
		)
	);
}

if ( $hejlocation_failed > 0 ) {
	WP_CLI::error( sprintf( '%d of %d cases failed.', $hejlocation_failed, count( $hejlocation_cases ) ) );
}

WP_CLI::success( sprintf( 'All %d cases passed.', count( $hejlocation_cases ) ) );
