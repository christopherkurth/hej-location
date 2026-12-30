<?php
/**
 * PHPStan stubs for the few WP-CLI symbols the plugin uses.
 *
 * Kept local instead of adding php-stubs/wp-cli-stubs as a dependency.
 *
 * @package HejChris\HejLocation
 */

// phpcs:disable

namespace {
	class WP_CLI {
		/**
		 * @param string                $name     Command name.
		 * @param callable|class-string $callable Command.
		 * @param array<string, mixed>  $args     Arguments.
		 */
		public static function add_command( string $name, $callable, array $args = array() ): bool {}

		/**
		 * @param string|\WP_Error $message Message.
		 * @param bool|int         $exit    Exit.
		 * @return never
		 */
		public static function error( $message, $exit = true ) {}

		public static function warning( string $message ): void {}

		public static function success( string $message ): void {}

		public static function log( string $message ): void {}

		/**
		 * @param string      $message Message.
		 * @param string|bool $group   Group.
		 */
		public static function debug( string $message, $group = false ): void {}

		/**
		 * @param string               $question   Question.
		 * @param array<string, mixed> $assoc_args Named arguments.
		 */
		public static function confirm( string $question, array $assoc_args = array() ): void {}
	}
}

namespace cli\progress {
	class Bar {
		public function tick( int $increment = 1, ?string $msg = null ): void {}

		public function finish(): void {}
	}
}

namespace WP_CLI\Utils {
	/**
	 * @param string            $format Format.
	 * @param array<mixed>      $items  Items.
	 * @param string[]|string   $fields Fields.
	 */
	function format_items( string $format, array $items, $fields ): void {}

	/**
	 * @param array<string, mixed> $assoc_args Named arguments.
	 * @param mixed                $default    Default value.
	 * @return mixed
	 */
	function get_flag_value( array $assoc_args, string $flag, $default = null ) {}

	function make_progress_bar( string $message, int $count, int $interval = 100 ): \cli\progress\Bar {}
}
