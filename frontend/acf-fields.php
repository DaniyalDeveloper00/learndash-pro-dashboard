<?php
/**
 * Frontend - registration fields (ACF) and data consent on the dashboard's "New account" and "Edit user" forms.
 *
 * Accounts made by an administrator or a group leader must collect the same data as the public registration form.
 * The ACF field groups shown on user registration (ACF location "User Form" is "Register" / "Add" / "All") are added
 * to the forms, with their labels, required flags and choices, and saved with ACF (update_field), so the values land
 * exactly where the registration form saves them. A required consent checkbox records who confirmed it and when.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/** Field types this form can show; other ACF types (images, repeaters ...) are left to wp-admin. */
function lddash_acf_supported_types() {
    return apply_filters( 'lddash_acf_field_types', [ 'text', 'number', 'email', 'url', 'textarea', 'select', 'radio', 'checkbox', 'true_false', 'date_picker' ] );
}

/** The ACF user fields of the registration form (deduplicated by field key). Empty when ACF is not active. */
function lddash_acf_user_fields() {
    static $cache = null; if ( $cache !== null ) { return $cache; }
    $cache = [];
    if ( ! function_exists( 'acf_get_field_groups' ) || ! function_exists( 'acf_get_fields' ) ) { return $cache; }
    $groups = [];
    foreach ( [ 'register', 'add' ] as $form ) {
        foreach ( (array) acf_get_field_groups( [ 'user_id' => 'new', 'user_form' => $form ] ) as $g ) { if ( ! empty( $g['key'] ) ) { $groups[ $g['key'] ] = $g; } }
    }
    foreach ( $groups as $g ) {
        foreach ( (array) acf_get_fields( $g ) as $f ) {
            if ( empty( $f['key'] ) || empty( $f['name'] ) || ! in_array( $f['type'] ?? '', lddash_acf_supported_types(), true ) ) { continue; }
            $cache[ $f['key'] ] = $f;
        }
    }
    $cache = apply_filters( 'lddash_acf_user_fields', $cache );
    return $cache;
}

/** True for a field that holds an identity number (cédula, document, NIT ...): must be unique per account. */
function lddash_acf_is_id_field( $f ) {
    if ( ! in_array( $f['type'] ?? '', [ 'text', 'number' ], true ) ) { return false; }   // the number itself, not a "document type" list
    $t = ( $f['name'] ?? '' ) . ' ' . ( $f['label'] ?? '' );
    return ! preg_match( '/tipo|type|clase/iu', $t ) && (bool) preg_match( '/c[eé]dula|documento|identificaci|\bdni\b|\bnit\b|id_?number/iu', $t );
}

/** HTML of one ACF field for the dashboard form. $val = current value (edit form) or null. */
function lddash_acf_field_html( $f, $val = null, $locked = false ) {
    if ( $locked ) {   // shown, not editable and not sent
        $shown = is_array( $val ) ? implode( ', ', array_map( 'strval', $val ) ) : (string) $val;
        return '<label class="ld-f"><span>' . esc_html( $f['label'] ?: $f['name'] ) . '</span><input type="text" value="' . esc_attr( $shown ) . '" disabled><small>' . esc_html__( 'Contact the administrator or your group leader to change it.', 'ld-pro-dashboard' ) . '</small></label>';
    }
    $key = esc_attr( $f['key'] ); $name = 'acf[' . $key . ']'; $req = ! empty( $f['required'] ); $type = $f['type'];
    $label = esc_html( $f['label'] ?: $f['name'] ) . ( $req ? ' <b style="color:var(--ld-danger)">*</b>' : '' );
    $val = $val === null ? ( $f['default_value'] ?? '' ) : $val;
    $ra = $req ? ' required' : ''; $ph = ! empty( $f['placeholder'] ) ? ' placeholder="' . esc_attr( $f['placeholder'] ) . '"' : '';
    $help = ! empty( $f['instructions'] ) ? '<small>' . esc_html( wp_strip_all_tags( $f['instructions'] ) ) . '</small>' : '';
    $choices = (array) ( $f['choices'] ?? [] );
    switch ( $type ) {
        case 'textarea':
            return '<label class="ld-f"><span>' . $label . '</span><textarea name="' . $name . '" rows="3"' . $ra . $ph . '>' . esc_textarea( is_scalar( $val ) ? (string) $val : '' ) . '</textarea>' . $help . '</label>';
        case 'select':
            $multi = ! empty( $f['multiple'] ); $vals = array_map( 'strval', (array) $val ); $o = $multi ? '' : '<option value="">—</option>';
            foreach ( $choices as $cv => $cl ) { $o .= '<option value="' . esc_attr( $cv ) . '"' . ( in_array( (string) $cv, $vals, true ) ? ' selected' : '' ) . '>' . esc_html( $cl ) . '</option>'; }
            return '<label class="ld-f"><span>' . $label . '</span><select name="' . $name . ( $multi ? '[]" multiple' : '"' ) . $ra . '>' . $o . '</select>' . $help . '</label>';
        case 'radio':
        case 'checkbox':
            $vals = array_map( 'strval', (array) $val ); $o = ''; $it = $type === 'radio' ? 'radio' : 'checkbox';
            foreach ( $choices as $cv => $cl ) { $o .= '<label class="ld-chk"><input type="' . $it . '" name="' . $name . ( $it === 'checkbox' ? '[]' : '' ) . '" value="' . esc_attr( $cv ) . '"' . ( in_array( (string) $cv, $vals, true ) ? ' checked' : '' ) . ( $req && $it === 'radio' ? ' required' : '' ) . '> ' . esc_html( $cl ) . '</label>'; }
            return '<div class="ld-f"><span>' . $label . '</span>' . $o . $help . '</div>';
        case 'true_false':
            $msg = ! empty( $f['message'] ) ? wp_strip_all_tags( $f['message'] ) : ( $f['label'] ?: $f['name'] );
            return '<div class="ld-f"><span>' . $label . '</span><label class="ld-chk"><input type="checkbox" name="' . $name . '" value="1"' . ( $val ? ' checked' : '' ) . $ra . '> ' . esc_html( $msg ) . '</label>' . $help . '</div>';
        case 'date_picker':
            $d = is_scalar( $val ) && preg_match( '/^(\d{4})(\d{2})(\d{2})$/', (string) $val, $m ) ? $m[1] . '-' . $m[2] . '-' . $m[3] : ( is_scalar( $val ) ? (string) $val : '' );
            return '<label class="ld-f"><span>' . $label . '</span><input type="date" name="' . $name . '" value="' . esc_attr( $d ) . '"' . $ra . '>' . $help . '</label>';
        default:   // text, number, email, url
            $it = in_array( $type, [ 'number', 'email', 'url' ], true ) ? $type : 'text';
            return '<label class="ld-f"><span>' . $label . '</span><input type="' . $it . '" name="' . $name . '" value="' . esc_attr( is_scalar( $val ) ? (string) $val : '' ) . '"' . $ra . $ph . '>' . $help . '</label>';
    }
}

/** Public URL of a legal page (by slug), or the WordPress privacy page / home page. */
function lddash_legal_url( $slug ) {
    $p = get_page_by_path( $slug );
    $url = $p ? get_permalink( $p ) : ( $slug === 'politica-de-tratamiento-de-datos-personales' && function_exists( 'get_privacy_policy_url' ) && get_privacy_policy_url() ? get_privacy_policy_url() : home_url( '/' . $slug . '/' ) );
    return apply_filters( 'lddash_legal_url', $url, $slug );
}

/** The required consent checkbox of the New account form. */
function lddash_consent_html() {
    $terms  = '<a href="' . esc_url( lddash_legal_url( 'terminos-y-condiciones' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Terms and conditions', 'ld-pro-dashboard' ) . '</a>';
    $policy = '<a href="' . esc_url( lddash_legal_url( 'politica-de-tratamiento-de-datos-personales' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Personal data processing policy', 'ld-pro-dashboard' ) . '</a>';
    /* translators: 1: link to the Terms and conditions, 2: link to the data processing policy */
    $text = sprintf( esc_html__( 'I confirm that this person authorized the processing of their personal data and accepts the %1$s and the %2$s.', 'ld-pro-dashboard' ), $terms, $policy );
    return '<label class="ld-chk ld-consent"><input type="checkbox" name="lddash_consent" value="1" required> <span>' . $text . '</span></label>';
}

/** Extra HTML for the New account form: ACF fields + consent. */
function lddash_newuser_extra_html() {
    $o = ''; foreach ( lddash_acf_user_fields() as $f ) { $o .= lddash_acf_field_html( $f ); }
    return ( $o ? '<div class="ld-fg">' . $o . '</div>' : '' ) . lddash_consent_html();
}

/** Extra HTML for the Edit user form: ACF fields with the account's current values. */
function lddash_edituser_extra_html( $uid ) {
    $o = '';
    foreach ( lddash_acf_user_fields() as $f ) { $v = function_exists( 'get_field' ) ? get_field( $f['key'], 'user_' . (int) $uid, false ) : get_user_meta( $uid, $f['name'], true ); $o .= lddash_acf_field_html( $f, $v === false ? '' : $v ); }
    return $o ? '<div class="ld-fg">' . $o . '</div>' : '';
}

/**
 * Checks the posted ACF values. Returns [ error message or '', clean values by field key ].
 * $uid = the account being edited (0 for a new account), so its own identity number is not a duplicate.
 */
function lddash_acf_validate( $post, $uid = 0, $skip = [] ) {
    $in = isset( $post['acf'] ) && is_array( $post['acf'] ) ? wp_unslash( $post['acf'] ) : []; $clean = [];
    foreach ( lddash_acf_user_fields() as $key => $f ) {
        if ( in_array( $key, $skip, true ) ) { continue; }   // locked: keep the saved value
        $raw = $in[ $key ] ?? null; $label = $f['label'] ?: $f['name']; $type = $f['type'];
        if ( in_array( $type, [ 'checkbox' ], true ) || ( $type === 'select' && ! empty( $f['multiple'] ) ) ) {
            $v = array_values( array_intersect( array_map( 'strval', (array) $raw ), array_map( 'strval', array_keys( (array) ( $f['choices'] ?? [] ) ) ) ) );
            $empty = ! $v;
        } elseif ( $type === 'true_false' ) {
            $v = empty( $raw ) ? 0 : 1; $empty = ! $v;
        } else {
            $v = $type === 'textarea' ? sanitize_textarea_field( (string) $raw ) : sanitize_text_field( (string) $raw ); $empty = $v === '';
            if ( ! $empty && in_array( $type, [ 'select', 'radio' ], true ) && ! array_key_exists( $v, (array) ( $f['choices'] ?? [] ) ) ) { return [ sprintf( __( 'Please choose a valid option for %s.', 'ld-pro-dashboard' ), $label ), [] ]; }
            if ( ! $empty && $type === 'email' && ! is_email( $v ) ) { return [ sprintf( __( 'Please enter a valid email for %s.', 'ld-pro-dashboard' ), $label ), [] ]; }
            if ( ! $empty && $type === 'number' && ! is_numeric( $v ) ) { return [ sprintf( __( '%s must be a number.', 'ld-pro-dashboard' ), $label ), [] ]; }
            if ( ! $empty && $type === 'url' ) { $v = esc_url_raw( $v ); }
            if ( ! $empty && $type === 'date_picker' ) { $v = preg_replace( '/[^0-9]/', '', $v ); if ( strlen( $v ) !== 8 ) { return [ sprintf( __( 'Please enter a valid date for %s.', 'ld-pro-dashboard' ), $label ), [] ]; } }
        }
        if ( $empty && ! empty( $f['required'] ) ) { return [ sprintf( __( '%s is required.', 'ld-pro-dashboard' ), $label ), [] ]; }
        if ( ! $empty && lddash_acf_is_id_field( $f ) && is_scalar( $v ) ) {
            $dupe = get_users( [ 'meta_key' => $f['name'], 'meta_value' => $v, 'number' => 1, 'fields' => 'ID', 'exclude' => $uid ? [ (int) $uid ] : [] ] );
            if ( $dupe ) { return [ sprintf( __( 'This %s is already registered to another account.', 'ld-pro-dashboard' ), $label ), [] ]; }
        }
        $clean[ $key ] = $v;
    }
    return [ '', $clean ];
}

/** Saves clean ACF values on a user, through ACF so the field reference is stored too. */
function lddash_acf_save( $uid, $clean ) {
    foreach ( $clean as $key => $v ) {
        if ( function_exists( 'update_field' ) ) { update_field( $key, $v, 'user_' . (int) $uid ); }
        else { $f = lddash_acf_user_fields()[ $key ] ?? null; if ( $f ) { update_user_meta( $uid, $f['name'], $v ); } }
    }
}

/* ---------- New account: validate before the account exists, save right after ---------- */
add_filter( 'lddash_user_create_errors', function ( $err, $post ) {
    if ( $err ) { return $err; }
    if ( empty( $post['lddash_consent'] ) ) { return __( 'Please confirm the data processing consent.', 'ld-pro-dashboard' ); }
    list( $e, $clean ) = lddash_acf_validate( $post ); $GLOBALS['lddash_acf_clean'] = $clean;
    return $e;
}, 10, 2 );
add_action( 'lddash_user_created', function ( $uid, $post ) {
    lddash_acf_save( $uid, $GLOBALS['lddash_acf_clean'] ?? [] );
    update_user_meta( $uid, 'lddash_consent_at', current_time( 'mysql', true ) );   // GMT
    update_user_meta( $uid, 'lddash_consent_by', get_current_user_id() );
    update_user_meta( $uid, 'lddash_consent_source', 'dashboard' );
}, 10, 2 );

/* ---------- Edit user: validate and save the ACF fields ---------- */
add_filter( 'lddash_user_update_errors', function ( $err, $post, $uid ) {
    if ( $err ) { return $err; }
    list( $e, $clean ) = lddash_acf_validate( $post, $uid ); $GLOBALS['lddash_acf_clean'] = $clean;
    return $e;
}, 10, 3 );
add_action( 'lddash_user_updated', function ( $uid ) { lddash_acf_save( $uid, $GLOBALS['lddash_acf_clean'] ?? [] ); }, 10, 1 );

/* ---------- My Profile (the learner's own account) ---------- */

/** Extra HTML for My Profile: the ACF fields with the user's values, all editable (an identity number must stay unique). */
function lddash_profile_extra_html( $uid ) {
    $o = '';
    foreach ( lddash_acf_user_fields() as $key => $f ) {
        $v = function_exists( 'get_field' ) ? get_field( $key, 'user_' . (int) $uid, false ) : get_user_meta( $uid, $f['name'], true );
        $o .= lddash_acf_field_html( $f, $v === false ? '' : $v );
    }
    return $o ? '<div class="ld-fg">' . $o . '</div>' : '';
}

add_filter( 'lddash_profile_save_errors', function ( $err, $post, $uid ) {
    if ( $err ) { return $err; }
    list( $e, $clean ) = lddash_acf_validate( $post, $uid ); $GLOBALS['lddash_acf_clean'] = $clean;
    return $e;
}, 10, 3 );
add_action( 'lddash_profile_saved', function ( $uid ) { lddash_acf_save( $uid, $GLOBALS['lddash_acf_clean'] ?? [] ); }, 10, 1 );

