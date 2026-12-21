<?php
/**
 * PHPStan bootstrap: constants that only exist at runtime.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

define( 'HEJ_LOCATION_VERSION', '0.0.0' );
define( 'HEJ_LOCATION_FILE', __DIR__ . '/../../hej-location.php' );
define( 'HEJ_LOCATION_PATH', __DIR__ . '/../../' );
define( 'HEJ_LOCATION_URL', 'https://example.org/wp-content/plugins/hej-location/' );

// Defined by wp-admin/includes/class-pclzip.php, which the WordPress stubs leave out.
define( 'PCLZIP_OPT_PATH', 77001 );
define( 'PCLZIP_OPT_BY_NAME', 77008 );
