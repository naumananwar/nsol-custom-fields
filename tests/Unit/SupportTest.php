<?php
namespace Nsol\CustomFields\Tests\Unit;

use Nsol\CustomFields\Fields\Support\AttachmentRules;
use Nsol\CustomFields\Fields\Support\Choices;
use Nsol\CustomFields\Fields\Support\DateFormats;
use Nsol\CustomFields\Fields\Support\PostQuery;
use PHPUnit\Framework\TestCase;

final class SupportTest extends TestCase {

	/* ---------------- Choices ---------------- */

	public function test_choices_parse(): void {
		$this->assertSame(
			array( 'red' => 'Red', 'blue' => 'Blue sky', 'Green' => 'Green', 'x' => 'x' ),
			Choices::parse( "red : Red\n blue:Blue sky \n\nGreen\nx :\nred : Duplicate" )
		);
	}

	public function test_choices_parse_keeps_colons_in_labels(): void {
		$this->assertSame( array( 'a' => 'Time: 5:30' ), Choices::parse( 'a : Time: 5:30' ) );
	}

	public function test_choices_split_values(): void {
		$this->assertSame( array( 'a', 'b' ), Choices::split_values( "a\n b \n\n" ) );
		$this->assertSame( array( 'a', 'b', 'c' ), Choices::split_values( 'a, b ,c' ) );
		$this->assertSame( array(), Choices::split_values( '  ' ) );
	}

	public function test_choices_to_list(): void {
		$this->assertSame( array(), Choices::to_list( null ) );
		$this->assertSame( array(), Choices::to_list( '' ) );
		$this->assertSame( array( '0' ), Choices::to_list( 0 ) );
		$this->assertSame( array( 'a', '2' ), Choices::to_list( array( 'a', '', 2, array( 'nested' ), null ) ) );
	}

	/* ---------------- DateFormats ---------------- */

	public function test_parse_rejects_overflow_and_garbage(): void {
		$this->assertNotNull( DateFormats::parse( '2024-02-29', 'Y-m-d' ) );
		$this->assertNull( DateFormats::parse( '2023-02-29', 'Y-m-d' ) );
		$this->assertNull( DateFormats::parse( '2024-13-01', 'Y-m-d' ) );
		$this->assertNull( DateFormats::parse( 'abc', 'Y-m-d' ) );
		$this->assertNull( DateFormats::parse( '2024-1-5', 'Y-m-d' ) );
	}

	public function test_date_round_trip_in_each_storage_format(): void {
		$this->assertSame( '20250131', DateFormats::from_input( '2025-01-31', 'Ymd', 'date' ) );
		$this->assertSame( '2025-01-31', DateFormats::to_input( '20250131', 'Ymd', 'date' ) );
		$this->assertSame( '2025-01-31', DateFormats::from_input( '2025-01-31', 'Y-m-d', 'date' ) );
		$this->assertSame( '1738281600', DateFormats::from_input( '2025-01-31', 'U', 'date' ) );
		$this->assertSame( '2025-01-31', DateFormats::to_input( '1738281600', 'U', 'date' ) );
	}

	public function test_from_input_edge_cases(): void {
		$this->assertSame( '', DateFormats::from_input( '', 'Ymd', 'date' ) );
		$this->assertSame( '', DateFormats::from_input( '   ', 'Ymd', 'date' ) );
		$this->assertNull( DateFormats::from_input( 'not a date', 'Ymd', 'date' ) );
		$this->assertNull( DateFormats::from_input( '2025-02-30', 'Ymd', 'date' ) );
		$this->assertSame( '20250131', DateFormats::from_input( '20250131', 'Ymd', 'date' ), 'already in storage format' );
	}

	public function test_date_only_values_ignore_the_time_zone(): void {
		$ny = new \DateTimeZone( 'America/New_York' );
		$this->assertSame( '1741478400', DateFormats::from_input( '2025-03-09', 'U', 'date', $ny ), 'midnight UTC, never shifted by DST' );
		$this->assertSame( '2025-03-09', DateFormats::to_input( '1741478400', 'U', 'date', $ny ) );
	}

	public function test_datetime_uses_the_given_zone_for_timestamps(): void {
		$ny = new \DateTimeZone( 'America/New_York' );
		$ts = DateFormats::from_input( '2025-01-31T09:30', 'U', 'datetime', $ny );
		$this->assertSame( ( new \DateTimeImmutable( '2025-01-31 09:30:00', $ny ) )->getTimestamp(), (int) $ts );
		$this->assertSame( '2025-01-31T09:30', DateFormats::to_input( $ts, 'U', 'datetime', $ny ) );
		$this->assertSame( '2025-01-31 09:30:00', DateFormats::from_input( '2025-01-31T09:30', 'Y-m-d H:i:s', 'datetime', $ny ) );
		$this->assertSame( '2025-01-31 09:30:45', DateFormats::from_input( '2025-01-31T09:30:45', 'Y-m-d H:i:s', 'datetime', $ny ) );
	}

	public function test_time_values(): void {
		$this->assertSame( '09:30:00', DateFormats::from_input( '09:30', 'H:i:s', 'time' ) );
		$this->assertSame( '09:30', DateFormats::to_input( '09:30:00', 'H:i:s', 'time' ) );
		$this->assertNull( DateFormats::from_input( '25:00', 'H:i:s', 'time' ) );
	}

	public function test_format_to_return_format(): void {
		$this->assertSame( '31/01/2025', DateFormats::format( '20250131', 'Ymd', 'd/m/Y', 'date' ) );
		$this->assertSame( 'Jan 31, 2025', DateFormats::format( '2025-01-31', 'Y-m-d', 'M j, Y', 'date' ) );
		$this->assertSame( '9:30 am', DateFormats::format( '09:30:00', 'H:i:s', 'g:i a', 'time' ) );
		$this->assertSame( 'garbage', DateFormats::format( 'garbage', 'Ymd', 'd/m/Y', 'date' ), 'unparseable values are returned untouched' );
	}

	/* ---------------- AttachmentRules ---------------- */

	public function test_extensions_parse(): void {
		$this->assertSame( array( 'jpg', 'png', 'pdf' ), AttachmentRules::extensions( 'JPG, .png  pdf, jpg, ../x, a b' === '' ? '' : 'JPG, .png  pdf, jpg' ) );
		$this->assertSame( array(), AttachmentRules::extensions( '' ) );
		$this->assertSame( array( 'tar' ), AttachmentRules::extensions( 'tar, <script>, ../etc' ) );
	}

	private function facts( array $over = array() ): array {
		return $over + array( 'ext' => 'jpg', 'size' => 1048576, 'width' => 800, 'height' => 600, 'is_image' => true );
	}

	public function test_attachment_rules(): void {
		$field = array( 'label' => 'Photo', 'type' => 'image' );
		$this->assertNull( AttachmentRules::check( $this->facts(), $field ) );
		$this->assertNotNull( AttachmentRules::check( $this->facts( array( 'is_image' => false ) ), $field ), 'must be an image' );
		$this->assertNotNull( AttachmentRules::check( $this->facts(), $field + array( 'mime_types' => 'png, gif' ) ), 'extension' );
		$this->assertNull( AttachmentRules::check( $this->facts(), $field + array( 'mime_types' => 'JPG' ) ) );
		$this->assertNotNull( AttachmentRules::check( $this->facts( array( 'size' => 100 ) ), $field + array( 'min_size' => 1 ) ), 'too small' );
		$this->assertNotNull( AttachmentRules::check( $this->facts( array( 'size' => 3 * 1048576 ) ), $field + array( 'max_size' => 2 ) ), 'too large' );
		$this->assertNotNull( AttachmentRules::check( $this->facts(), $field + array( 'min_width' => 1000 ) ) );
		$this->assertNotNull( AttachmentRules::check( $this->facts(), $field + array( 'max_height' => 500 ) ) );
		$this->assertNull( AttachmentRules::check( $this->facts(), $field + array( 'min_width' => 800, 'max_width' => 800, 'min_height' => 600, 'max_height' => 600 ) ), 'bounds are inclusive' );
	}

	public function test_offloaded_files_skip_size_checks_but_not_type_checks(): void {
		$field = array( 'label' => 'F', 'type' => 'file', 'max_size' => 1, 'min_size' => 1, 'mime_types' => 'pdf' );
		$this->assertNull( AttachmentRules::check( $this->facts( array( 'size' => -1, 'ext' => 'pdf', 'is_image' => false ) ), $field ) );
		$this->assertNotNull( AttachmentRules::check( $this->facts( array( 'size' => -1, 'ext' => 'exe', 'is_image' => false ) ), $field ) );
	}

	public function test_dimension_limits_do_not_apply_to_non_images(): void {
		$field = array( 'label' => 'F', 'type' => 'file', 'min_width' => 5000 );
		$this->assertNull( AttachmentRules::check( $this->facts( array( 'is_image' => false, 'width' => 0, 'ext' => 'pdf' ) ), $field ) );
	}

	/* ---------------- PostQuery ---------------- */

	public function test_post_query_defaults(): void {
		$args = PostQuery::args( array(), array( 'post', 'page' ) );
		$this->assertSame( array( 'post', 'page' ), $args['post_type'] );
		$this->assertSame( 'any', $args['post_status'] );
		$this->assertSame( 20, $args['posts_per_page'] );
		$this->assertArrayNotHasKey( 's', $args );
		$this->assertArrayNotHasKey( 'tax_query', $args );
	}

	public function test_post_query_filters(): void {
		$args = PostQuery::args(
			array( 'post_type' => array( 'page' ), 'post_status' => array( 'publish' ), 'taxonomy' => array( 'category:news', 'category:blog', 'post_tag:php' ) ),
			array( 'post' ),
			' hello ',
			3,
			500
		);
		$this->assertSame( array( 'page' ), $args['post_type'] );
		$this->assertSame( array( 'publish' ), $args['post_status'] );
		$this->assertSame( 'hello', $args['s'] );
		$this->assertSame( 3, $args['paged'] );
		$this->assertSame( 100, $args['posts_per_page'], 'page size is capped' );
		$this->assertSame( 'AND', $args['tax_query']['relation'] );
		$this->assertSame( array( 'news', 'blog' ), $args['tax_query'][0]['terms'] );
		$this->assertSame( 'post_tag', $args['tax_query'][1]['taxonomy'] );
	}

	public function test_post_query_ignores_junk_filters(): void {
		$args = PostQuery::args( array( 'post_type' => 'nope', 'taxonomy' => array( 'no-colon', array( 'x' ) ), 'post_status' => array( '' ) ), array( 'post' ), '', 0 );
		$this->assertSame( array( 'post' ), $args['post_type'] );
		$this->assertArrayNotHasKey( 'tax_query', $args );
		$this->assertSame( 'any', $args['post_status'] );
		$this->assertSame( 1, $args['paged'] );
	}
}
