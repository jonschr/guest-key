<?php
defined( 'ABSPATH' ) || exit;

$args = Guest_Key_Content_Abilities::args(
	'Manage ACF post fields',
	'List applicable ACF fields, read supported values, validate or update one field using ACF form authorization, validation and save hooks. Requires ACF 6.8.11+. Supports standard ACF value fields, including media, choices, groups, repeaters, flexible content and clones. Rejects hidden, disabled, readonly, presentation-only and unsupported custom fields. Nested values use stable subfield keys; row collections are replaced as supplied, so preserve unchanged entries. Uses stable field keys. Does not require or change public REST exposure. Each update is a separate write; command batches stop at the failing operation and retain prior results. Custom plugin hooks may transform values or have side effects, as in the WordPress editor.',
	'fields',
	array(
		'action' => array( 'type' => 'string', 'enum' => array( 'list', 'get', 'validate', 'update' ) ),
		'post_id' => array( 'type' => 'integer', 'minimum' => 1 ),
		'field_key' => array( 'type' => 'string', 'pattern' => '^field_', 'description' => 'Stable ACF field key from list; required except for list.' ),
		'value' => array( 'type' => array( 'string', 'number', 'boolean', 'array', 'object', 'null' ), 'description' => 'Required for validate/update. Use the field’s native JSON value: strings, numbers, booleans, attachment IDs, arrays or objects. Discover settings, sub_fields and layouts with list; get returns unformatted values. Gallery takes a complete ordered array of image IDs. Container objects use stable subfield keys; flexible rows include acf_fc_layout. Read first and preserve unchanged entries. Image alt text/captions use the native media REST endpoint.' ),
	),
	array( 'action', 'post_id' )
);
$args['execute_callback'] = array( 'Guest_Key_ACF_Abilities', 'fields' );
wp_register_ability( 'guest-key/manage-acf-fields', $args );
