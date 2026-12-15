<?php
namespace Nsol\CustomFields\Tests\Unit;

use Nsol\CustomFields\Api\InputMapper;
use Nsol\CustomFields\Api\Output;
use Nsol\CustomFields\Api\RowLoop;
use PHPUnit\Framework\TestCase;

final class DeveloperApiTest extends TestCase {

	protected function setUp(): void {
		RowLoop::reset();
	}

	private function loop( string $selector, array $rows, string $ref = 'post_1', bool $implicit = false, ?array $field = null ): bool {
		return RowLoop::have_rows( $selector, $ref, static fn() => $rows, $implicit, null === $field ? null : static fn() => $field );
	}

	/** Run a whole loop and collect what the body saw. */
	private function walk( string $selector, array $rows, ?callable $body = null ): array {
		$seen = array();
		while ( $this->loop( $selector, $rows ) ) {
			$row    = RowLoop::the_row();
			$seen[] = $body ? $body( $row ) : $row;
		}
		return $seen;
	}

	/* ------------------------------------------------------------------ RowLoop */

	public function test_loop_visits_every_row_in_order_and_ends(): void {
		$rows = array( array( 't' => 'a' ), array( 't' => 'b' ), array( 't' => 'c' ) );
		$seen = $this->walk( 'slides', $rows, static fn() => RowLoop::sub_field( 't' ) . RowLoop::index() );
		$this->assertSame( array( 'a1', 'b2', 'c3' ), $seen );
		$this->assertSame( 0, RowLoop::depth(), 'a finished loop leaves nothing behind' );
		$this->assertSame( 0, RowLoop::index() );
		$this->assertNull( RowLoop::sub_field( 't' ) );
		$this->assertFalse( RowLoop::row() );
	}

	public function test_the_same_field_can_be_looped_twice(): void {
		$rows = array( array( 'n' => 1 ), array( 'n' => 2 ) );
		$this->assertSame( array( 1, 2 ), $this->walk( 'x', $rows, static fn() => RowLoop::sub_field( 'n' ) ) );
		$this->assertSame( array( 1, 2 ), $this->walk( 'x', $rows, static fn() => RowLoop::sub_field( 'n' ) ) );
	}

	public function test_no_rows_means_no_loop(): void {
		$this->assertFalse( $this->loop( 'x', array() ) );
		$this->assertFalse( RowLoop::have_rows( 'x', 'post_1', static fn() => null, false ) );
		$this->assertFalse( RowLoop::have_rows( 'x', 'post_1', static fn() => 'a string', false ) );
		$this->assertFalse( RowLoop::the_row(), 'no loop is open' );
		$this->assertSame( 0, RowLoop::depth() );
	}

	public function test_nested_loops_read_the_sub_field_of_the_current_row(): void {
		$rows = array(
			array( 'title' => 'one', 'buttons' => array( array( 'label' => 'a' ), array( 'label' => 'b' ) ) ),
			array( 'title' => 'two', 'buttons' => array() ),
			array( 'title' => 'three', 'buttons' => array( array( 'label' => 'c' ) ) ),
		);
		$trace = array();
		while ( $this->loop( 'slides', $rows ) ) {
			RowLoop::the_row();
			$trace[] = 'T:' . RowLoop::sub_field( 'title' );
			while ( RowLoop::have_rows( 'buttons', 'post_1', static fn() => null, true ) ) {
				RowLoop::the_row();
				$trace[] = 'B:' . RowLoop::sub_field( 'label' ) . '@' . RowLoop::index();
			}
			$trace[] = 'back:' . RowLoop::sub_field( 'title' ) . '@' . RowLoop::index();
		}
		$this->assertSame( array( 'T:one', 'B:a@1', 'B:b@2', 'back:one@1', 'T:two', 'back:two@2', 'T:three', 'B:c@1', 'back:three@3' ), $trace );
		$this->assertSame( 0, RowLoop::depth() );
	}

	public function test_three_levels_deep(): void {
		$rows = array( array( 'a' => array( array( 'b' => array( array( 'v' => 'x' ), array( 'v' => 'y' ) ) ) ) ) );
		$out  = array();
		while ( $this->loop( 'top', $rows ) ) {
			RowLoop::the_row();
			while ( RowLoop::have_rows( 'a', '', static fn() => null, true ) ) {
				RowLoop::the_row();
				while ( RowLoop::have_rows( 'b', '', static fn() => null, true ) ) {
					RowLoop::the_row();
					$out[] = RowLoop::sub_field( 'v' ) . RowLoop::depth();
				}
			}
		}
		$this->assertSame( array( 'x3', 'y3' ), $out );
	}

	public function test_an_explicit_object_starts_a_separate_top_level_loop(): void {
		$outer = array( array( 'ref' => 'x' ) );
		$other = array( array( 'v' => 'from-other-post' ) );
		$this->assertTrue( $this->loop( 'outer', $outer ) );
		RowLoop::the_row();
		$this->assertTrue( RowLoop::have_rows( 'inner', 'post_9', static fn() => $other, false ), 'explicit object: fetched, not read from the row' );
		RowLoop::the_row();
		$this->assertSame( 'from-other-post', RowLoop::sub_field( 'v' ) );
		$this->assertSame( 2, RowLoop::depth() );
	}

	public function test_flexible_layout_names_and_the_whole_row(): void {
		$rows = array( array( 'acf_fc_layout' => 'hero', 'h' => 'Hi' ), array( 'acf_fc_layout' => 'text', 'body' => 'B' ) );
		$seen = $this->walk( 'sections', $rows, static fn() => RowLoop::layout() . ':' . count( RowLoop::row() ) );
		$this->assertSame( array( 'hero:2', 'text:2' ), $seen );
		$this->assertFalse( RowLoop::layout() );
	}

	public function test_sub_field_definitions_follow_layouts_and_nesting(): void {
		$field = array(
			'name'    => 'sections',
			'layouts' => array(
				array( 'name' => 'hero', 'sub_fields' => array( array( 'name' => 'h', 'type' => 'text' ), array( 'name' => 'items', 'type' => 'repeater', 'sub_fields' => array( array( 'name' => 'body', 'type' => 'wysiwyg' ) ) ) ) ),
				array( 'name' => 'text', 'sub_fields' => array( array( 'name' => 'h', 'type' => 'wysiwyg' ) ) ),
			),
		);
		$rows = array(
			array( 'acf_fc_layout' => 'hero', 'h' => 'x', 'items' => array( array( 'body' => '<p>b</p>' ) ) ),
			array( 'acf_fc_layout' => 'text', 'h' => '<p>y</p>' ),
		);
		$types = array();
		while ( $this->loop( 'sections', $rows, 'post_1', false, $field ) ) {
			RowLoop::the_row();
			$types[] = RowLoop::sub_field_def( 'h' )['type'];     // same name, different type per layout
			$types[] = RowLoop::sub_field_def( 'nope' )['type'] ?? 'none';
			while ( RowLoop::have_rows( 'items', '', static fn() => null, true ) ) {
				RowLoop::the_row();
				$types[] = RowLoop::sub_field_def( 'body' )['type'];
			}
		}
		$this->assertSame( array( 'text', 'none', 'wysiwyg', 'wysiwyg', 'none' ), $types );
	}

	public function test_reset_clears_an_abandoned_loop(): void {
		$rows = array( array( 'n' => 1 ), array( 'n' => 2 ), array( 'n' => 3 ) );
		$this->assertTrue( $this->loop( 'x', $rows ) );
		RowLoop::the_row();
		RowLoop::reset(); // as after a `break`
		$this->assertSame( 0, RowLoop::depth() );
		$this->assertSame( array( 1, 2, 3 ), $this->walk( 'x', $rows, static fn() => RowLoop::sub_field( 'n' ) ), 'starts again from the first row' );
	}

	public function test_non_array_rows_do_not_break_the_loop(): void {
		$seen = $this->walk( 'x', array( 'bad', array( 'n' => 1 ) ), static fn( $row ) => $row );
		$this->assertSame( array( false, array( 'n' => 1 ) ), $seen );
	}

	/* ------------------------------------------------------------------ Output */

	public function test_plain_text_is_escaped(): void {
		$this->assertSame( '&lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;q&quot;', Output::to_html( '<script>alert(1)</script> & "q"', 'text' ) );
		$this->assertSame( '&lt;b&gt;x&lt;/b&gt;', Output::to_html( '<b>x</b>', '' ), 'an unknown field is treated as text' );
		$this->assertSame( '42', Output::to_html( 42, 'number' ) );
		$this->assertSame( '1.5', Output::to_html( 1.5, 'number' ) );
	}

	public function test_html_types_are_filtered_not_escaped(): void {
		foreach ( Output::HTML_TYPES as $type ) {
			$out = Output::to_html( '<p onclick="x()">Hi</p><script>bad()</script>', $type );
			$this->assertStringContainsString( '<p', $out, $type );
			$this->assertStringNotContainsString( '<script', $out, $type );
			$this->assertStringNotContainsString( 'onclick', $out, $type );
		}
	}

	public function test_empty_and_boolean_values(): void {
		foreach ( array( null, false, '' ) as $empty ) {
			$this->assertSame( '', Output::to_html( $empty, 'text' ) );
		}
		$this->assertSame( '1', Output::to_html( true, 'true_false' ) );
		$this->assertSame( '0', Output::to_html( 0, 'number' ) );
		$this->assertSame( '0', Output::to_html( '0', 'text' ), 'zero is a value' );
	}

	public function test_arrays_print_urls_or_lists_and_never_structures(): void {
		$this->assertSame( 'https://x.test/a.png', Output::to_html( array( 'url' => 'https://x.test/a.png', 'alt' => 'a' ), 'image' ) );
		$this->assertSame( '', Output::to_html( array( 'url' => 'javascript:alert(1)' ), 'image' ), 'dangerous URL schemes are dropped' );
		$this->assertSame( 'a, b &amp; c, 3', Output::to_html( array( 'a', 'b & c', 3 ), 'checkbox' ) );
		$this->assertSame( 'a, c', Output::to_html( array( 'a', array( 'rows' => 1 ), 'c' ), 'text' ), 'nested structures are skipped' );
		$this->assertSame( '', Output::to_html( array( array( 'sub' => 'row' ) ), 'repeater' ) );
		$this->assertSame( 'https://x.test/1.png, https://x.test/2.png', Output::to_html( array( array( 'url' => 'https://x.test/1.png' ), array( 'url' => 'https://x.test/2.png' ) ), 'gallery' ) );
	}

	/* ------------------------------------------------------------------ InputMapper */

	private function text( string $name ): array {
		return array( 'key' => 'field_' . $name, 'name' => $name, 'type' => 'text' );
	}

	public function test_plain_values_pass_through(): void {
		$this->assertSame( 'x', InputMapper::to_input( $this->text( 'a' ), 'x' ) );
		$this->assertSame( array( 1, 2 ), InputMapper::to_input( array( 'key' => 'field_c', 'name' => 'c', 'type' => 'checkbox' ), array( 1, 2 ) ) );
	}

	public function test_group_and_repeater_are_keyed_by_field_key(): void {
		$group = array( 'key' => 'field_g', 'name' => 'g', 'type' => 'group', 'sub_fields' => array( $this->text( 'city' ), $this->text( 'zip' ) ) );
		$this->assertSame( array( 'field_city' => 'Paris' ), InputMapper::to_input( $group, array( 'city' => 'Paris', 'ignored' => 'x' ) ) );

		$repeater = array( 'key' => 'field_r', 'name' => 'r', 'type' => 'repeater', 'sub_fields' => array( $this->text( 'title' ), array( 'key' => 'field_in', 'name' => 'inner', 'type' => 'repeater', 'sub_fields' => array( $this->text( 'label' ) ) ) ) );
		$out = InputMapper::to_input( $repeater, array( array( 'title' => 'A', 'inner' => array( array( 'label' => 'x' ), array( 'label' => 'y' ) ) ), 'not-a-row', array( 'title' => 'B' ) ) );
		$this->assertSame(
			array(
				array( 'field_title' => 'A', 'field_in' => array( array( 'field_label' => 'x' ), array( 'field_label' => 'y' ) ) ),
				array( 'field_title' => 'B' ),
			),
			$out
		);
		$this->assertSame( array(), InputMapper::to_input( $repeater, 'nonsense' ) );
	}

	public function test_flexible_rows_carry_their_layout_and_unknown_layouts_are_dropped(): void {
		$flex = array(
			'key' => 'field_f', 'name' => 'f', 'type' => 'flexible_content',
			'layouts' => array(
				array( 'name' => 'hero', 'sub_fields' => array( $this->text( 'h' ) ) ),
				array( 'name' => 'text', 'sub_fields' => array( $this->text( 'body' ) ) ),
			),
		);
		$out = InputMapper::to_input(
			$flex,
			array(
				array( 'acf_fc_layout' => 'hero', 'h' => 'Hi', 'body' => 'wrong layout field' ),
				array( 'acf_fc_layout' => 'evil', 'h' => 'x' ),
				array( 'h' => 'no layout' ),
				array( 'acf_fc_layout' => 'text', 'body' => 'B' ),
			)
		);
		$this->assertSame( array( array( '_layout' => 'hero', 'field_h' => 'Hi' ), array( '_layout' => 'text', 'field_body' => 'B' ) ), $out );
	}
}
