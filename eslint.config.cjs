/**
 * ESLint config: the wp-scripts default plus the WordPress script packages.
 *
 * The @wordpress/* imports are not installed: wp-scripts maps them to the
 * scripts WordPress ships (wp.element, wp.data …) and lists them in the
 * generated *.asset.php. ESLint must not ask to install them.
 */
const defaultConfig = require( '@wordpress/scripts/config/eslint.config.cjs' );

module.exports = [
	...defaultConfig,
	{
		files: [ 'src-js/**/*.js' ],
		rules: {
			'import/no-unresolved': [ 'error', { ignore: [ '^@wordpress/' ] } ],
			'import/no-extraneous-dependencies': 'off',
		},
		languageOptions: {
			globals: {
				window: 'readonly',
				document: 'readonly',
				navigator: 'readonly',
			},
		},
	},
];
