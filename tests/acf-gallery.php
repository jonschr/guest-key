<?php
/** wp --user=admin eval-file tests/acf-gallery.php; optionally set GUEST_KEY_ACF_TEST_PLUGIN. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) || ! Guest_Key_Access::administrator() ) { throw new RuntimeException( 'Use a local administrator.' ); }
error_reporting( E_ALL & ~E_DEPRECATED );
if ( ! function_exists( 'acf_filter_save_values' ) && getenv( 'GUEST_KEY_ACF_TEST_PLUGIN' ) ) { require getenv( 'GUEST_KEY_ACF_TEST_PLUGIN' ); acf()->init(); }
if ( ! function_exists( 'acf_filter_save_values' ) ) { throw new RuntimeException( 'ACF 6.8.11+ is required.' ); }
$checks = 0; $id = null; $media = array();
$assert = static function ( $ok, $message ) use ( &$checks ) { if ( ! $ok ) { throw new RuntimeException( $message ); } ++$checks; echo "PASS: $message\n"; };
$call = static function ( $action, $value = null, $key = 'field_gk_gallery' ) use ( &$id ) {
	$args = array( 'action' => $action, 'post_id' => $id, 'field_key' => $key );
	if ( null !== $value ) { $args['value'] = $value; }
	return wp_get_ability( 'guest-key/manage-acf-fields' )->execute( $args );
};
$deny = static function () { return false; };
$allowed = static function () { return array(); };
$reverse = static function ( $value ) { return array_reverse( $value ); };
$block = static function ( $check, $post_id, $name ) use ( &$id ) { return (int) $post_id === $id && 'gk_gallery' === $name ? false : $check; };
acf_add_local_field_group( array( 'key' => 'group_gk_gallery', 'title' => 'Guest Key gallery fixture', 'show_in_rest' => false,
	'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'post' ) ) ),
	'fields' => array(
		array( 'key' => 'field_gk_gallery', 'name' => 'gk_gallery', 'label' => 'Gallery', 'type' => 'gallery', 'min' => 2, 'max' => 3, 'mime_types' => 'gif' ),
		array( 'key' => 'field_gk_image', 'name' => 'gk_image', 'label' => 'Image', 'type' => 'image' ),
		array( 'key' => 'field_gk_file', 'name' => 'gk_file', 'label' => 'File', 'type' => 'file' ),
		array( 'key' => 'field_gk_gallery_empty', 'name' => 'gk_gallery_empty', 'label' => 'Optional gallery', 'type' => 'gallery' ),
		array( 'key' => 'field_gk_gallery_width', 'name' => 'gk_gallery_width', 'label' => 'Wide gallery', 'type' => 'gallery', 'min_width' => 100 ),
	) ) );
add_filter( 'acf/is_trusted_save_context', '__return_false' );
try {
	$id = wp_insert_post( array( 'post_title' => 'Temporary Guest Key gallery fixture', 'post_status' => 'draft' ) );
	for ( $i = 0; $i < 4; ++$i ) {
		$r = wp_get_ability( 'guest-key/upload-media' )->execute( array( 'filename' => 'guest-key-gallery-test.gif', 'base64' => 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ) );
		$assert( ! is_wp_error( $r ) && 201 === $r['status'], 'Create temporary image attachment' );
		$media[] = $r['data']['id'];
	}
	foreach ( array( 'image', 'file' ) as $type ) {
		$r = $call( 'update', $media[0], 'field_gk_' . $type );
		$assert( ! is_wp_error( $r ) && $media[0] === (int) $r['value'], 'Save single ' . $type . ' field through ACF' );
	}
	acf_add_local_field_group( array( 'key' => 'group_gk_attachment', 'title' => 'Attachment fixture', 'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'attachment' ) ) ), 'fields' => array( array( 'key' => 'field_gk_attachment_credit', 'name' => 'gk_attachment_credit', 'label' => 'Credit', 'type' => 'text' ) ) ) );
	$r = wp_get_ability( 'guest-key/manage-acf-fields' )->execute( array( 'action' => 'update', 'post_id' => $media[0], 'field_key' => 'field_gk_attachment_credit', 'value' => 'Updated credit' ) );
	$assert( ! is_wp_error( $r ) && 'Updated credit' === get_post_meta( $media[0], 'gk_attachment_credit', true ), 'Attachment ACF fields use their native attachment form context' );
	$original = array_slice( $media, 0, 3 );
	$assert( ! is_wp_error( $call( 'validate', $original ) ) && ! metadata_exists( 'post', $id, 'gk_gallery' ), 'Gallery validation does not write' );
	$r = $call( 'update', $original );
	$assert( ! is_wp_error( $r ) && $original === array_map( 'intval', $r['value'] ) && 'field_gk_gallery' === get_post_meta( $id, '_gk_gallery', true ), 'Save ordered gallery and ACF field reference' );
	$read = $call( 'get' );
	$replacement = array_map( 'intval', $read['value'] ); $replacement[1] = $media[3];
	$r = Guest_Key_Commands::run( array( 'commands' => array( array( 'command' => 'post acf update', 'input' => array( 'post_id' => $id, 'field_key' => 'field_gk_gallery', 'value' => $replacement ) ) ) ) );
	$assert( $r['ok'] && $replacement === array_map( 'intval', get_field( 'field_gk_gallery', $id, false ) ), 'Replace one gallery image through commands, retaining other images and order' );
	$r = wp_get_ability( 'guest-key/request' )->execute( array( 'method' => 'POST', 'path' => '/wp/v2/media/' . $media[3], 'parameters' => array( 'alt_text' => 'Updated gallery alt', 'caption' => 'Updated gallery caption' ) ) );
	$assert( ! is_wp_error( $r ) && 'Updated gallery alt' === get_post_meta( $media[3], '_wp_attachment_image_alt', true ) && 'Updated gallery caption' === get_post( $media[3] )->post_excerpt, 'Edit individual gallery image alt text and caption through native media REST' );
	$assert( $replacement === array_map( 'intval', get_field( 'field_gk_gallery', $id, false ) ), 'Media detail edits preserve gallery membership and order' );
	foreach ( array( array( $media[0] ), $media, array( $id, $media[0] ), array( PHP_INT_MAX, $media[0] ), 'not an array', array( -1 ), array( 'bad' ), array( array( 'ID' => $media[0] ) ) ) as $invalid ) {
		$assert( is_wp_error( $call( 'update', $invalid ) ) && $replacement === array_map( 'intval', get_field( 'field_gk_gallery', $id, false ) ), 'Reject invalid gallery input without altering saved images' );
	}
	$assert( is_wp_error( $call( 'validate', array( $media[0] ), 'field_gk_gallery_width' ) ), 'ACF attachment dimension validation is enforced' );
	add_filter( 'acf/prepare_field/key=field_gk_gallery', $deny );
	$assert( is_wp_error( $call( 'update', $original ) ), 'Hidden galleries cannot be updated' );
	remove_filter( 'acf/prepare_field/key=field_gk_gallery', $deny );
	add_filter( 'acf/form/post/allowed_field_keys', $allowed );
	$assert( is_wp_error( $call( 'update', $original ) ), 'Galleries obey native ACF allowed-field authorization' );
	remove_filter( 'acf/form/post/allowed_field_keys', $allowed );
	add_filter( 'acf/update_value/key=field_gk_gallery', $reverse );
	$r = $call( 'update', $replacement );
	$assert( ! is_wp_error( $r ) && array_reverse( $replacement ) === array_map( 'intval', $r['value'] ), 'Gallery saves retain custom update hooks' );
	remove_filter( 'acf/update_value/key=field_gk_gallery', $reverse );
	add_filter( 'update_post_metadata', $block, 10, 3 );
	$r = $call( 'update', $original );
	$assert( is_wp_error( $r ) && 'guest_key_acf_save' === $r->get_error_code(), 'Blocked gallery storage is reported as a failure' );
	remove_filter( 'update_post_metadata', $block );
	$assert( ! is_wp_error( $call( 'update', array(), 'field_gk_gallery_empty' ) ), 'Optional galleries can be cleared with an empty array' );
	$native = wp_get_ability( 'guest-key/save-post' )->execute( array( 'id' => $id, 'meta' => array( 'gk_gallery' => $original ) ) );
	$assert( is_wp_error( $native ) && 'post acf update' === $native->get_error_data()['required_pathway'], 'Generic metadata does not bypass ACF gallery protection' );
} finally {
	remove_filter( 'acf/is_trusted_save_context', '__return_false' );
	remove_filter( 'acf/prepare_field/key=field_gk_gallery', $deny );
	remove_filter( 'acf/form/post/allowed_field_keys', $allowed );
	remove_filter( 'acf/update_value/key=field_gk_gallery', $reverse );
	remove_filter( 'update_post_metadata', $block );
	if ( $id ) { wp_delete_post( $id, true ); }
	foreach ( $media as $attachment_id ) { wp_delete_attachment( $attachment_id, true ); }
	acf_remove_local_field_group( 'group_gk_gallery' );
	acf_remove_local_field_group( 'group_gk_attachment' );
}
echo "Completed $checks gallery checks; temporary content removed.\n";
