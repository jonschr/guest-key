<?php
/** wp --user=admin eval-file tests/acf-value-types.php; optionally set GUEST_KEY_ACF_TEST_PLUGIN. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) || ! Guest_Key_Access::administrator() ) { throw new RuntimeException( 'Use a local administrator.' ); }
error_reporting( E_ALL & ~E_DEPRECATED );
if ( ! function_exists( 'acf_filter_save_values' ) && getenv( 'GUEST_KEY_ACF_TEST_PLUGIN' ) ) { require getenv( 'GUEST_KEY_ACF_TEST_PLUGIN' ); acf()->init(); }
if ( ! function_exists( 'acf_filter_save_values' ) ) { throw new RuntimeException( 'ACF 6.8.11+ is required.' ); }
$checks = 0; $id = null;
$assert = static function ( $ok, $message ) use ( &$checks ) { if ( ! $ok ) { throw new RuntimeException( $message ); } ++$checks; echo "PASS: $message\n"; };
$call = static function ( $action, $key, $value = null ) use ( &$id ) {
	$args = array( 'action' => $action, 'post_id' => $id, 'field_key' => 'field_gk_' . $key );
	if ( null !== $value ) { $args['value'] = $value; }
	return wp_get_ability( 'guest-key/manage-acf-fields' )->execute( $args );
};
$fixtures = array(
	'textarea' => "First line\nSecond line", 'wysiwyg' => '<p>Editable content</p>', 'email' => 'test@example.org', 'password' => 'fixture value', 'number' => 12.5, 'range' => 5,
	'select' => 'one', 'checkbox' => array( 'one', 'two' ), 'radio' => 'two', 'button_group' => 'one', 'true_false' => false,
	'link' => array( 'url' => 'https://example.org/', 'title' => 'Example', 'target' => '_blank' ),
	'date_picker' => '20261204', 'date_time_picker' => '2026-12-04 12:30:00', 'time_picker' => '12:30:00', 'color_picker' => '#123456',
	'oembed' => 'https://example.org/video', 'google_map' => array( 'address' => 'Test address', 'lat' => 31.5, 'lng' => -97.1 ),
);
$fields = array();
foreach ( $fixtures as $type => $value ) {
	$fields[] = array( 'key' => 'field_gk_' . $type, 'name' => 'gk_' . $type, 'label' => $type, 'type' => $type, 'choices' => array( 'one' => 'One', 'two' => 'Two' ) );
}
foreach ( array( 'post_object', 'relationship', 'page_link', 'user', 'taxonomy' ) as $type ) { $fields[] = array( 'key' => 'field_gk_' . $type, 'name' => 'gk_' . $type, 'label' => $type, 'type' => $type, 'taxonomy' => 'category' ); }
$fields[] = array( 'key' => 'field_gk_group', 'name' => 'gk_group', 'label' => 'Group', 'type' => 'group', 'sub_fields' => array(
	array( 'key' => 'field_gk_group_title', 'name' => 'title', 'label' => 'Title', 'type' => 'text', 'required' => 1 ),
	array( 'key' => 'field_gk_group_url', 'name' => 'url', 'label' => 'URL', 'type' => 'url' ),
) );
$fields[] = array( 'key' => 'field_gk_repeater', 'name' => 'gk_repeater', 'label' => 'Repeater', 'type' => 'repeater', 'sub_fields' => array(
	array( 'key' => 'field_gk_row_title', 'name' => 'title', 'label' => 'Title', 'type' => 'text', 'required' => 1 ),
	array( 'key' => 'field_gk_row_group', 'name' => 'details', 'label' => 'Details', 'type' => 'group', 'sub_fields' => array(
		array( 'key' => 'field_gk_row_url', 'name' => 'url', 'label' => 'URL', 'type' => 'url' ),
	) ),
) );
$fields[] = array( 'key' => 'field_gk_flexible', 'name' => 'gk_flexible', 'label' => 'Flexible', 'type' => 'flexible_content', 'layouts' => array(
	'layout_gk_hero' => array( 'key' => 'layout_gk_hero', 'name' => 'hero', 'label' => 'Hero', 'display' => 'block', 'sub_fields' => array( array( 'key' => 'field_gk_hero_title', 'name' => 'title', 'label' => 'Title', 'type' => 'text' ) ) ),
) );
foreach ( array( 'group', 'seamless' ) as $display ) { $fields[] = array( 'key' => 'field_gk_clone_' . $display, 'name' => 'gk_clone_' . $display, 'label' => 'Clone ' . $display, 'type' => 'clone', 'clone' => array( 'field_gk_textarea' ), 'display' => $display, 'prefix_name' => 1 ); }
$deny = static function () { return false; };
$readonly = static function ( $field ) { $field['readonly'] = 1; return $field; };
$short_circuit = static function ( $check, $value, $post_id, $field ) { return 'field_gk_group_title' === $field['key'] ? false : $check; };
$block = static function ( $check, $post_id, $name ) use ( &$id ) { return (int) $post_id === $id && 'gk_group_title' === $name ? false : $check; };
$changed_access = static function () use ( $readonly ) { add_filter( 'acf/prepare_field/key=field_gk_group_title', $readonly ); };
acf_add_local_field_group( array( 'key' => 'group_gk_values', 'title' => 'Guest Key values fixture', 'show_in_rest' => false, 'fields' => $fields,
	'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'post' ) ) ) ) );
try {
	$id = wp_insert_post( array( 'post_title' => 'Temporary Guest Key ACF values fixture', 'post_status' => 'draft' ) );
	$fixtures['post_object'] = $id; $fixtures['relationship'] = array( $id ); $fixtures['page_link'] = $id; $fixtures['user'] = get_current_user_id(); $fixtures['taxonomy'] = array( (int) get_option( 'default_category' ) );
	foreach ( $fixtures as $type => $value ) {
		$r = $call( 'update', $type, $value );
		$assert( ! is_wp_error( $r ) && 'field_gk_' . $type === get_post_meta( $id, '_gk_' . $type, true ), 'Native validation and save support ' . $type . ( is_wp_error( $r ) ? ': ' . $r->get_error_message() : '' ) );
	}
	$assert( '0' === get_post_meta( $id, 'gk_true_false', true ), 'JSON false is saved as ACF unchecked value' );
	foreach ( array( 'group', 'seamless' ) as $display ) {
		$key = 'group' === $display ? 'field_gk_textarea' : 'field_gk_clone_seamless_field_gk_textarea';
		$r = $call( 'update', 'clone_' . $display, array( $key => 'Cloned text' ) );
		$assert( ! is_wp_error( $r ) && 'Cloned text' === get_post_meta( $id, 'gk_clone_' . $display . '_gk_textarea', true ), 'Save ' . $display . ' clone using native field key and name mapping' . ( is_wp_error( $r ) ? ': ' . $r->get_error_message() : '' ) );
	}
	foreach ( array( 'number', 'link', 'select', 'user' ) as $type ) { $assert( ! is_wp_error( $call( 'update', $type, '' ) ), 'Optional ' . $type . ' fields can be cleared as in an ACF form' ); }
	$group = array( 'field_gk_group_title' => 'Keep title', 'field_gk_group_url' => 'https://example.org/old' );
	$r = $call( 'update', 'group', $group );
	$assert( ! is_wp_error( $r ) && 'Keep title' === get_post_meta( $id, 'gk_group_title', true ), 'Group children are saved through native ACF storage' );
	$group['field_gk_group_url'] = 'https://example.org/new';
	$r = $call( 'update', 'group', $group );
	$assert( ! is_wp_error( $r ) && 'Keep title' === $r['value']['field_gk_group_title'] && $group['field_gk_group_url'] === $r['value']['field_gk_group_url'], 'Update one nested field while preserving its sibling' );
	$rows = array( array( 'field_gk_row_title' => 'First', 'field_gk_row_group' => array( 'field_gk_row_url' => 'https://example.org/first' ) ), array( 'field_gk_row_title' => 'Second' ) );
	$r = $call( 'update', 'repeater', $rows );
	$assert( ! is_wp_error( $r ) && 'https://example.org/first' === get_post_meta( $id, 'gk_repeater_0_details_url', true ), 'Repeater with nested group saves its leaf values' );
	$r = $call( 'update', 'repeater', array_slice( $rows, 0, 1 ) );
	$assert( ! is_wp_error( $r ) && ! metadata_exists( 'post', $id, 'gk_repeater_1_title' ), 'Removing repeater rows verifies native child deletion' );
	$r = $call( 'update', 'flexible', array( array( 'acf_fc_layout' => 'hero', 'field_gk_hero_title' => 'Hero title' ) ) );
	$assert( ! is_wp_error( $r ) && 'Hero title' === get_post_meta( $id, 'gk_flexible_0_title', true ), 'Flexible content saves the selected layout and its child fields' );
	foreach ( array( array( 'group', array( 'unknown_key' => 'bad' ) ), array( 'group', array( 'field_gk_group_title' => '' ) ), array( 'group', array( 'field_gk_group_url' => 'invalid URL' ) ), array( 'repeater', array( 'bad row' ) ), array( 'flexible', array( array( 'acf_fc_layout' => 'unknown' ) ) ), array( 'select', 'unknown' ), array( 'number', array( 'bad' ) ), array( 'link', array( 'url' => array() ) ) ) as $invalid ) {
		$assert( is_wp_error( $call( 'update', $invalid[0], $invalid[1] ) ), 'Reject malformed or invalid ' . $invalid[0] . ' input' );
	}
	add_filter( 'acf/prepare_field/key=field_gk_group_title', $deny );
	$assert( is_wp_error( $call( 'update', 'group', $group ) ), 'Nested hidden fields cannot be written' );
	remove_filter( 'acf/prepare_field/key=field_gk_group_title', $deny );
	add_filter( 'acf/prepare_field/key=field_gk_group_title', $readonly );
	$assert( is_wp_error( $call( 'update', 'group', $group ) ), 'Nested readonly fields cannot be written' );
	remove_filter( 'acf/prepare_field/key=field_gk_group_title', $readonly );
	add_action( 'acf/validate_save_post', $changed_access, 20 );
	$assert( is_wp_error( $call( 'update', 'group', $group ) ), 'Nested access is rechecked after validation' );
	remove_action( 'acf/validate_save_post', $changed_access, 20 );
	remove_filter( 'acf/prepare_field/key=field_gk_group_title', $readonly );
	add_filter( 'acf/pre_update_value', $short_circuit, 99, 4 );
	$r = $call( 'update', 'group', $group );
	$assert( is_wp_error( $r ) && 'guest_key_acf_save' === $r->get_error_code(), 'A child save intercepted by ACF hooks is not falsely reported as persisted' );
	remove_filter( 'acf/pre_update_value', $short_circuit, 99 );
	add_filter( 'update_post_metadata', $block, 10, 3 );
	$group['field_gk_group_title'] = 'Blocked title';
	$r = $call( 'update', 'group', $group );
	$assert( is_wp_error( $r ) && 'guest_key_acf_save' === $r->get_error_code() && 'Keep title' === get_post_meta( $id, 'gk_group_title', true ), 'Failed nested storage is reported even when the parent metadata succeeds' );
} finally {
	remove_filter( 'acf/prepare_field/key=field_gk_group_title', $deny );
	remove_filter( 'acf/prepare_field/key=field_gk_group_title', $readonly );
	remove_action( 'acf/validate_save_post', $changed_access, 20 );
	remove_filter( 'acf/pre_update_value', $short_circuit, 99 );
	remove_filter( 'update_post_metadata', $block );
	if ( $id ) { wp_delete_post( $id, true ); }
	acf_remove_local_field_group( 'group_gk_values' );
}
echo "Completed $checks field-type checks; temporary content removed.\n";
