<?php
/**
 * Sizing: the maximum width and the fallback shape for placeholders (SPEC F9, §9 v0.2 tests).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Tests;

use Performant\ClickToLoadEmbeds\Settings;
use Performant\ClickToLoadEmbeds\Sizing;
use WP_UnitTestCase;

/**
 * Covers Sizing.
 */
class SizingTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
	}

	public function tear_down() {
		delete_option( Settings::OPTION );
		parent::tear_down();
	}

	/**
	 * Whole numbers from 200 to 2000 are accepted, as text or as an int.
	 *
	 * @dataProvider valid_widths
	 *
	 * @param mixed $value A posted or stored width.
	 */
	public function test_valid_width_accepts_whole_numbers_from_200_to_2000( $value ) {
		$this->assertTrue( Sizing::valid_width( $value ) );
	}

	public static function valid_widths(): array {
		return array(
			'200 as text'  => array( '200' ),
			'2000 as text' => array( '2000' ),
			'200 as int'   => array( 200 ),
			'2000 as int'  => array( 2000 ),
		);
	}

	/**
	 * Anything else is refused.
	 *
	 * @dataProvider invalid_widths
	 *
	 * @param mixed $value A posted or stored width.
	 */
	public function test_valid_width_refuses_anything_else( $value ) {
		$this->assertFalse( Sizing::valid_width( $value ) );
	}

	public static function invalid_widths(): array {
		return array(
			'199'         => array( '199' ),
			'2001'        => array( '2001' ),
			'abc'         => array( 'abc' ),
			'negative'    => array( '-400' ),
			'decimal'     => array( '400.5' ),
			'with px'     => array( ' 400px' ),
			'empty'       => array( '' ),
			'float'       => array( 400.0 ),
			'null'        => array( null ),
			'int too big' => array( 5000 ),
		);
	}

	public function test_with_no_maximum_the_placeholder_is_unchanged() {
		$this->assertNull( Sizing::max_width( 640 ) );
		$this->assertNull( Sizing::max_width( null ) );
		$this->assertSame( '', Sizing::style( 640 ) );
	}

	public function test_a_maximum_only_narrows() {
		update_option( Settings::OPTION, array( 'max_width' => 400 ) );
		$this->assertSame( 400, Sizing::max_width( 640 ) );
		$this->assertSame( 300, Sizing::max_width( 300 ) );
		$this->assertSame( 400, Sizing::max_width( null ) );
	}

	public function test_style_is_the_one_custom_property() {
		update_option( Settings::OPTION, array( 'max_width' => 400 ) );
		$this->assertSame( '--perfembed-max:400px', Sizing::style( 640 ) );
		$this->assertSame( '--perfembed-max:300px', Sizing::style( 300 ) );
	}

	public function test_a_stored_bad_maximum_is_ignored() {
		update_option( Settings::OPTION, array( 'max_width' => 'abc' ) );
		$this->assertNull( Sizing::max_width( 640 ) );
		$this->assertSame( '', Sizing::style( 640 ) );
	}

	public function test_fallback_ratio_is_16_by_9_by_default() {
		$this->assertSame( '16 / 9', Sizing::fallback_ratio() );
	}

	public function test_fallback_ratio_can_be_4_by_3() {
		update_option( Settings::OPTION, array( 'fallback_ratio' => '4:3' ) );
		$this->assertSame( '4 / 3', Sizing::fallback_ratio() );
	}
}
