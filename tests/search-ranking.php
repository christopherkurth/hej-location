<?php
/**
 * Checks the order of the place search against known cases.
 *
 * Needs the full place database (cities500). Run on a site with:
 * wp eval-file tests/search-ranking.php --use-include
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

use HejChris\Location\Places\Providers;

defined( 'ABSPATH' ) || exit;

// Query, language, expected first hit: name and country code.
$hej_location_cases = array(
	array( 'Rom', 'en', 'Rome', 'IT' ),
	array( 'Rom', 'de', 'Rom', 'IT' ),
	array( 'Mün', 'de', 'München', 'DE' ),
	array( 'Ber', 'de', 'Berlin', 'DE' ),
	array( 'Ber', 'en', 'Berlin', 'DE' ),
	array( 'Paris', 'de', 'Paris', 'FR' ),
	array( 'Paris', 'en', 'Paris', 'FR' ),
	array( 'Jena', 'de', 'Jena', 'DE' ),
);

$hej_location_failed = 0;

foreach ( $hej_location_cases as list( $hej_location_query, $hej_location_lang, $hej_location_name, $hej_location_country ) ) {
	$hej_location_first = Providers::active()->search( $hej_location_query, $hej_location_lang, 10 )[0] ?? null;
	$hej_location_ok    = null !== $hej_location_first && $hej_location_name === $hej_location_first->name && $hej_location_country === $hej_location_first->country_code;

	if ( ! $hej_location_ok ) {
		++$hej_location_failed;
	}

	WP_CLI::log(
		sprintf(
			'%s "%s" (%s) → %s',
			$hej_location_ok ? 'OK  ' : 'FAIL',
			$hej_location_query,
			$hej_location_lang,
			null === $hej_location_first ? '–' : $hej_location_first->name . ', ' . $hej_location_first->country_code
		)
	);
}

if ( $hej_location_failed > 0 ) {
	WP_CLI::error( sprintf( '%d of %d cases failed.', $hej_location_failed, count( $hej_location_cases ) ) );
}

WP_CLI::success( sprintf( 'All %d cases passed.', count( $hej_location_cases ) ) );
