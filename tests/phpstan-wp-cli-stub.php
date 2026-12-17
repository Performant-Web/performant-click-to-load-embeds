<?php
/**
 * The few WP_CLI methods we call, for PHPStan (WP-CLI isn't loaded when it analyses).
 *
 * @package Performant\ClickToLoadEmbeds
 */

/**
 * WP-CLI's static API.
 */
class WP_CLI {

	/**
	 * @param string   $name     Command name.
	 * @param callable $callable The handler.
	 * @param array<string, mixed> $args Registration arguments.
	 */
	public static function add_command( string $name, $callable, array $args = array() ): bool {}

	/**
	 * @param string $message Line to print.
	 */
	public static function log( string $message ): void {}

	/**
	 * @param string $message Success message.
	 */
	public static function success( string $message ): void {}

	/**
	 * @param string $message Error message.
	 * @return never
	 */
	public static function error( string $message ) {}
}
