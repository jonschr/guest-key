<?php
defined( 'ABSPATH' ) || exit;

/** ACF form saves for existing posts, independent of public REST exposure. */
final class Guest_Key_ACF_Abilities {
	private static function error( $code, $message, $post_id, $key = null, $extra = array() ) {
		return new WP_Error( 'guest_key_acf_' . $code, $message, array_merge( array( 'post_id' => $post_id, 'field_key' => $key ), $extra ) );
	}

	private static function supported( $field ) {
		return in_array( $field['type'], array( 'text', 'textarea', 'wysiwyg', 'url', 'email', 'password', 'number', 'range', 'select', 'checkbox', 'radio', 'button_group', 'true_false', 'image', 'file', 'gallery', 'link', 'post_object', 'page_link', 'relationship', 'taxonomy', 'user', 'date_picker', 'date_time_picker', 'time_picker', 'color_picker', 'oembed', 'google_map', 'group', 'clone', 'repeater', 'flexible_content' ), true );
	}

	private static function schema( $schema ) {
		$aliases = array( 'int' => 'integer', 'float' => 'number', 'double' => 'number' );
		foreach ( $schema as $key => $value ) {
			if ( 'type' === $key ) {
				$normalize = static function ( $type ) use ( $aliases ) { return $aliases[ $type ] ?? $type; };
				$schema[ $key ] = is_array( $value ) ? array_map( $normalize, $value ) : $normalize( $value );
			} elseif ( is_array( $value ) ) { $schema[ $key ] = self::schema( $value ); }
		}
		return $schema;
	}

	private static function form_value( $value ) {
		if ( is_array( $value ) ) { return array_map( array( __CLASS__, 'form_value' ), $value ); }
		if ( null === $value ) { return ''; }
		return is_bool( $value ) ? ( $value ? '1' : '0' ) : $value;
	}

	private static function describe_field( $field ) {
		$result = array( 'field_key' => $field['key'], 'name' => $field['name'], 'label' => $field['label'], 'type' => $field['type'] );
		foreach ( array( 'required', 'readonly', 'disabled', 'conditional_logic', 'choices', 'multiple', 'min', 'max', 'maxlength', 'mime_types', 'return_format' ) as $setting ) {
			if ( isset( $field[ $setting ] ) ) { $result[ $setting ] = $field[ $setting ]; }
		}
		if ( isset( $field['sub_fields'] ) ) { $result['sub_fields'] = array_map( array( __CLASS__, 'describe_field' ), $field['sub_fields'] ); }
		foreach ( $field['layouts'] ?? array() as $layout ) {
			$result['layouts'][] = array( 'name' => $layout['name'], 'label' => $layout['label'], 'sub_fields' => array_map( array( __CLASS__, 'describe_field' ), $layout['sub_fields'] ) );
		}
		return $result;
	}

	/** Check submitted form shapes and prepare every supplied child before ACF's own validation/save. */
	private static function check_value( $field, $value, $id, $input, $name = null ) {
		if ( null !== $name ) { $field['name'] = $name; }
		$field['value'] = acf_get_value( $id, $field );
		$prepared = acf_prepare_field( $field );
		if ( ! $prepared || ( $prepared['key'] !== $field['key'] && ( empty( $field['_clone'] ) || $prepared['key'] !== ( $field['__key'] ?? '' ) ) ) || ! empty( $prepared['readonly'] ) || ! empty( $prepared['disabled'] ) || ! self::supported( $prepared ) ) { return self::error( 'denied', 'This field is hidden, readonly, disabled or unsupported.', $id, $field['key'] ); }
		$type = $prepared['type'];
		if ( in_array( $type, array( 'group', 'clone', 'repeater', 'flexible_content' ), true ) ) {
			if ( ! is_array( $value ) ) { return self::error( 'invalid', 'Container fields require an object keyed by stable subfield keys, or an ordered array of row objects.', $id, $field['key'] ); }
			$is_object = in_array( $type, array( 'group', 'clone' ), true );
			if ( ! $is_object && array_values( $value ) !== $value ) { return self::error( 'invalid', 'Repeater and flexible content fields require ordered rows.', $id, $field['key'] ); }
			$rows = $is_object ? array( $value ) : $value;
			if ( ! $is_object && ! empty( $prepared['max'] ) && count( $rows ) > (int) $prepared['max'] ) { acf_add_validation_error( $input, 'Field exceeds the maximum number of rows.' ); }
			foreach ( $rows as $i => $row ) {
				if ( ! is_array( $row ) ) { return self::error( 'invalid', 'Each row must be an object keyed by stable subfield keys.', $id, $field['key'] ); }
				$children = $prepared['sub_fields'] ?? array();
				if ( 'flexible_content' === $type ) {
					$layouts = array_column( $prepared['layouts'], null, 'name' );
					if ( ! is_string( $row['acf_fc_layout'] ?? null ) || ! isset( $layouts[ $row['acf_fc_layout'] ] ) ) { return self::error( 'invalid', 'Each flexible content row requires an existing acf_fc_layout name.', $id, $field['key'] ); }
					$children = $layouts[ $row['acf_fc_layout'] ]['sub_fields'];
					unset( $row['acf_fc_layout'] );
				}
				$children = array_column( $children, null, 'key' );
				foreach ( $row as $key => $child_value ) {
					if ( ! isset( $children[ $key ] ) ) { return self::error( 'invalid', 'Use stable subfield keys belonging to this container or layout.', $id, $field['key'] ); }
					$prefix = 'clone' === $type ? substr( $field['name'], 0, -strlen( $field['_name'] ) ) : $field['name'] . '_' . ( $is_object ? '' : $i . '_' );
					$result = self::check_value( $children[ $key ], $child_value, $id, $input . ( $is_object ? '' : '[' . $i . ']' ) . '[' . $key . ']', $prefix . $children[ $key ]['name'] );
					if ( is_wp_error( $result ) ) { return $result; }
				}
			}
		} elseif ( in_array( $type, array( 'image', 'file', 'gallery' ), true ) ) {
			$ids = 'gallery' === $type ? $value : ( '' === $value || null === $value ? array() : array( $value ) );
			if ( ! is_array( $ids ) || array_values( $ids ) !== $ids ) { return self::error( 'invalid', 'Gallery fields require an ordered array of attachment IDs.', $id, $field['key'] ); }
			foreach ( $ids as $attachment_id ) {
				if ( ! is_int( $attachment_id ) || $attachment_id < 1 ) { return self::error( 'invalid', 'Media fields require positive integer attachment IDs.', $id, $field['key'] ); }
				if ( ! current_user_can( 'read_post', $attachment_id ) ) { return self::error( 'denied', 'Your account cannot access an attachment.', $id, $field['key'] ); }
				$attachment = wp_prepare_attachment_for_js( $attachment_id );
				if ( ! $attachment ) { return self::error( 'invalid', 'Choose existing attachments.', $id, $field['key'] ); }
				foreach ( acf_validate_attachment( $attachment, $prepared, 'prepare' ) as $message ) { acf_add_validation_error( $input, $message ); }
			}
			if ( 'gallery' === $type && ! empty( $prepared['max'] ) && count( $ids ) > (int) $prepared['max'] ) { acf_add_validation_error( $input, 'Gallery exceeds the maximum number of selections.' ); }
		} else {
			if ( '' === $value || null === $value ) { return true; }
			$schema = self::schema( acf_get_field_rest_schema( $prepared ) );
			// Text and URL form semantics include empty strings and protocol-relative URLs.
			if ( in_array( $type, array( 'text', 'textarea', 'wysiwyg', 'url', 'email', 'password', 'oembed', 'date_picker', 'date_time_picker', 'time_picker', 'color_picker' ), true ) ) { $schema = array( 'type' => 'string' ); }
			$result = rest_validate_value_from_schema( $value, $schema, $input );
			if ( is_wp_error( $result ) ) { return self::error( 'invalid', $result->get_error_message(), $id, $field['key'] ); }
			$field_type = acf_get_field_type( $type );
			if ( method_exists( $field_type, 'validate_rest_value' ) ) {
				$result = $field_type->validate_rest_value( true, $value, $prepared );
				if ( is_wp_error( $result ) ) { acf_add_validation_error( $input, $result->get_error_message() ); }
			}
		}
		return true;
	}

	public static function fields( $input ) {
		$id = (int) $input['post_id'];
		$key = $input['field_key'] ?? null;
		if ( ! Guest_Key_Access::administrator() || ! current_user_can( 'edit_post', $id ) ) {
			return self::error( 'denied', 'Your account cannot edit this post.', $id, $key );
		}
		$post = get_post( $id );
		if ( ! $post || wp_is_post_revision( $id ) || 0 === strpos( $post->post_type, 'acf-' ) ) {
			return self::error( 'invalid', 'Provide an existing content post, excluding revisions and ACF definitions.', $id, $key );
		}
		if ( ! function_exists( 'acf_filter_save_values' ) || ! function_exists( 'acf_validate_save_post' ) || ! function_exists( 'acf_save_post' ) || version_compare( acf_get_setting( 'version' ), '6.8.11', '<' ) ) {
			return self::error( 'unavailable', 'This pathway requires active ACF 6.8.11 or later with its form-save APIs.', $id, $key );
		}
		// ACF's form hooks consume request and form state. Isolate each command in a batch.
		$previous_post = $_POST;
		$previous_request = $_REQUEST;
		$form = acf_get_store( 'form' )->get();
		$errors = acf()->validation->errors;
		$untrusted = static function () { return false; };
		add_filter( 'acf/is_trusted_save_context', $untrusted, PHP_INT_MAX );
		try {
			$context = 'attachment' === $post->post_type ? 'attachment' : 'post';
			$_POST = array( 'post_ID' => $id, 'post_id' => $id, 'post_type' => $post->post_type, '_acf_post_id' => $id, '_acf_screen' => $context, 'acf' => array() );
			$_REQUEST = $_POST;
			acf_set_form_data( array( 'post_id' => $id, 'screen' => $context ) );
			acf_reset_validation_errors();
			$fields = array();
			$definitions = array();
			$screen = array( 'post_id' => $id, 'post_type' => $post->post_type );
			foreach ( acf_get_field_groups( $screen ) as $group ) {
				foreach ( (array) acf_get_fields( $group ) as $field ) {
					$root_key = acf_get_field_root_key( $field );
					if ( $root_key && $root_key !== $field['key'] ) { $field = acf_get_field( $root_key ); }
					if ( ! $field || isset( $definitions[ $field['key'] ] ) ) { continue; }
					$field['value'] = acf_get_value( $id, $field );
					$prepared = acf_prepare_field( $field );
					if ( ! $prepared ) { continue; }
					$reason = '';
					if ( $field['key'] !== $prepared['key'] || ! self::supported( $field ) || ! self::supported( $prepared ) ) {
						$reason = 'This field type is not supported. Use its native editing workflow.';
					} elseif ( ! empty( $prepared['readonly'] ) || ! empty( $prepared['disabled'] ) ) {
						$reason = 'ACF marks this field readonly or disabled for this context.';
					}
					$definitions[ $field['key'] ] = $field;
					$fields[ $field['key'] ] = array_merge( self::describe_field( $prepared ), array( 'name' => $field['name'], 'group_key' => $group['key'], 'can_edit' => ! $reason, 'restriction' => $reason ) );
				}
			}
			$args = array( 'context' => $context, 'post_id' => $id, 'screen' => $screen, 'lists' => array(), 'render_ids' => array() );
			$allowed = acf_filter_save_values( array_fill_keys( array_keys( $fields ), '' ), $args );
			$fields = array_intersect_key( $fields, $allowed );
			if ( 'list' === $input['action'] ) { return array_values( $fields ); }
			if ( ! $key || ! acf_get_field( $key ) ) { return self::error( 'unknown_field', 'Provide an existing stable ACF field_key from post acf list.', $id, $key ); }
			if ( ! isset( $fields[ $key ] ) ) { return self::error( 'denied', 'This field is hidden, disallowed, or does not belong to an applicable field group.', $id, $key ); }
			$field = $fields[ $key ];
			if ( ! $field['can_edit'] ) { return self::error( 'unsupported_field', $field['restriction'], $id, $key ); }
			if ( 'get' === $input['action'] ) {
				return array_merge( $field, array( 'exists' => metadata_exists( 'post', $id, $field['name'] ), 'value' => get_field( $key, $id, false ) ) );
			}
			if ( ! array_key_exists( 'value', $input ) ) { return self::error( 'invalid', 'Provide a value for validation or update.', $id, $key ); }
			$checked = self::check_value( $definitions[ $key ], $input['value'], $id, 'acf[' . $key . ']' );
			if ( is_wp_error( $checked ) ) { return $checked; }
			// Match ACF form input: WP-slash for native metadata storage; hooks see the same form shape.
			$_POST['acf'] = wp_slash( array( $key => self::form_value( $input['value'] ) ) );
			$_REQUEST = $_POST;
			if ( ! acf_validate_save_post() ) {
				return self::error( 'validation', 'ACF validation rejected the field; no save was attempted.', $id, $key, array( 'errors' => acf_get_validation_errors() ) );
			}
			if ( 'validate' === $input['action'] ) { return array( 'post_id' => $id, 'field_key' => $key, 'valid' => true ); }
			// Hooks may change access during validation. Recheck native object and ACF save restrictions.
			if ( ! current_user_can( 'edit_post', $id ) || ! acf_filter_save_values( array( $key => '' ), $args ) ) { return self::error( 'denied', 'Access changed during validation.', $id, $key ); }
			$current_field = acf_get_field( $key );
			$current_field['value'] = acf_get_value( $id, $current_field );
			$prepared = acf_prepare_field( $current_field );
			if ( ! $prepared || $key !== $prepared['key'] ) { return self::error( 'denied', 'Field access changed during validation.', $id, $key ); }
			$checked = self::check_value( $current_field, $input['value'], $id, 'acf[' . $key . ']' );
			if ( is_wp_error( $checked ) ) { return $checked; }
			if ( acf_get_validation_errors() ) { return self::error( 'validation', 'Field restrictions changed during validation.', $id, $key, array( 'errors' => acf_get_validation_errors() ) ); }
			$short_circuit = false;
			$observe_acf = static function ( $check ) use ( &$short_circuit ) {
				if ( null !== $check ) { $short_circuit = true; }
				return $check;
			};
			$expected = array();
			$deleted = array();
			$observe = static function ( $check, $post_id, $name, $value ) use ( &$expected, &$deleted, $id ) {
				if ( (int) $post_id === $id ) { $expected[ $name ] = is_scalar( $value ) ? (string) $value : $value; unset( $deleted[ $name ] ); }
				return $check;
			};
			$observe_delete = static function ( $check, $post_id, $name ) use ( &$expected, &$deleted, $id ) {
				if ( (int) $post_id === $id ) { $deleted[ $name ] = true; unset( $expected[ $name ] ); }
				return $check;
			};
			add_filter( 'acf/pre_update_value', $observe_acf, PHP_INT_MAX );
			add_filter( 'acf/pre_update_metadata', $observe_acf, PHP_INT_MAX );
			add_filter( 'update_post_metadata', $observe, PHP_INT_MAX, 4 );
			add_filter( 'delete_post_metadata', $observe_delete, PHP_INT_MAX, 3 );
			try { $accepted = acf_save_post( $id ); }
			finally {
				remove_filter( 'acf/pre_update_value', $observe_acf, PHP_INT_MAX );
				remove_filter( 'acf/pre_update_metadata', $observe_acf, PHP_INT_MAX );
				remove_filter( 'update_post_metadata', $observe, PHP_INT_MAX );
				remove_filter( 'delete_post_metadata', $observe_delete, PHP_INT_MAX );
			}
			// Containers store children separately. Verify every observed write/deletion, not only the parent.
			$persisted = $accepted && ! $short_circuit && $expected && get_post_meta( $id, '_' . $field['name'], true ) === $key;
			foreach ( $expected as $name => $value ) { $persisted = $persisted && get_post_meta( $id, $name, true ) === $value; }
			foreach ( $deleted as $name => $unused ) { $persisted = $persisted && ! metadata_exists( 'post', $id, $name ); }
			if ( ! $persisted ) {
				return self::error( 'save', 'ACF did not persist the expected field values and references. Inspect current values before retrying; save hooks may have made changes.', $id, $key,
					array( 'value' => get_field( $key, $id, false ), 'reference' => get_post_meta( $id, '_' . $field['name'], true ) ) );
			}
			acf_flush_value_cache( $id, $field['name'] );
			return array( 'post_id' => $id, 'field_key' => $key, 'value' => get_field( $key, $id, false ), 'exists' => metadata_exists( 'post', $id, $field['name'] ) );
		} finally {
			remove_filter( 'acf/is_trusted_save_context', $untrusted, PHP_INT_MAX );
			$_POST = $previous_post;
			$_REQUEST = $previous_request;
			acf_get_store( 'form' )->reset();
			acf_get_store( 'form' )->set( $form );
			acf()->validation->errors = $errors;
		}
	}
}
