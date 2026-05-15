<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action('wp_ajax_nopriv_firebase_otp_verify', 'firebase_otp_verify_handler');
add_action('wp_ajax_firebase_otp_verify', 'firebase_otp_verify_handler');

function firebase_otp_verify_handler() {
    check_ajax_referer('firebase_otp_nonce', 'nonce');

    if ( !isset($_POST['idToken']) || empty($_POST['idToken']) ) {
        wp_send_json_error(array('message' => 'No ID token provided.'));
    }

    $id_token = sanitize_text_field($_POST['idToken']);
    $api_key = get_option('firebase_api_key');

    if ( empty($api_key) ) {
        wp_send_json_error(array('message' => 'Firebase API Key is not configured on the server.'));
    }

    // Verify ID token using Google Identity Toolkit REST API
    $response = wp_remote_post( 'https://identitytoolkit.googleapis.com/v1/accounts:lookup?key=' . $api_key, array(
        'body'    => json_encode( array( 'idToken' => $id_token ) ),
        'headers' => array( 'Content-Type' => 'application/json' ),
    ) );

    if ( is_wp_error( $response ) ) {
        wp_send_json_error(array('message' => 'Failed to connect to Firebase verification server.'));
    }

    $body = json_decode( wp_remote_retrieve_body( $response ), true );

    if ( isset( $body['error'] ) ) {
        wp_send_json_error(array('message' => 'Invalid ID token: ' . $body['error']['message']));
    }

    if ( !isset( $body['users'] ) || empty( $body['users'] ) ) {
        wp_send_json_error(array('message' => 'No user found for the provided token.'));
    }

    $firebase_user = $body['users'][0];
    $phone_number = isset($firebase_user['phoneNumber']) ? $firebase_user['phoneNumber'] : '';

    if ( empty($phone_number) ) {
        wp_send_json_error(array('message' => 'No phone number associated with this token.'));
    }

    // Check if user exists in WP by phone number
    $users = get_users(array(
        'meta_key' => 'firebase_phone_number',
        'meta_value' => $phone_number,
        'number' => 1,
        'count_total' => false
    ));

    $user_id = null;

    if ( !empty($users) ) {
        // User exists, get ID
        $user_id = $users[0]->ID;
    } else {
        // Create new user
        $username = sanitize_user($phone_number, true);
        if ( username_exists($username) ) {
            $username = $username . '_' . wp_generate_password(4, false);
        }

        $user_data = array(
            'user_login' => $username,
            'user_pass'  => wp_generate_password(16, false),
            'role'       => 'subscriber' // Default role
        );

        $user_id = wp_insert_user( $user_data );

        if ( is_wp_error( $user_id ) ) {
            wp_send_json_error(array('message' => 'Failed to create user in WordPress.'));
        }

        update_user_meta( $user_id, 'firebase_phone_number', $phone_number );
    }

    // Log the user in
    clean_user_cache( $user_id );
    wp_clear_auth_cookie();
    wp_set_current_user( $user_id );
    wp_set_auth_cookie( $user_id, true );

    wp_send_json_success(array('message' => 'Logged in successfully.', 'redirect' => home_url()));
}
