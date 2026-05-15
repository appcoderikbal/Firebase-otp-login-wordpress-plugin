<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'admin_menu', 'firebase_otp_add_admin_menu' );
function firebase_otp_add_admin_menu() {
    add_options_page(
        'Firebase OTP Settings',
        'Firebase OTP',
        'manage_options',
        'firebase-otp-settings',
        'firebase_otp_settings_page'
    );
}

add_action( 'admin_init', 'firebase_otp_settings_init' );
function firebase_otp_settings_init() {
    register_setting( 'firebase_otp_pluginPage', 'firebase_api_key' );
    register_setting( 'firebase_otp_pluginPage', 'firebase_auth_domain' );
    register_setting( 'firebase_otp_pluginPage', 'firebase_project_id' );
    register_setting( 'firebase_otp_pluginPage', 'firebase_storage_bucket' );
    register_setting( 'firebase_otp_pluginPage', 'firebase_messaging_sender_id' );
    register_setting( 'firebase_otp_pluginPage', 'firebase_app_id' );

    add_settings_section(
        'firebase_otp_pluginPage_section',
        __( 'Firebase Configuration', 'wordpress' ),
        'firebase_otp_settings_section_callback',
        'firebase_otp_pluginPage'
    );

    $fields = array(
        'firebase_api_key' => 'API Key',
        'firebase_auth_domain' => 'Auth Domain',
        'firebase_project_id' => 'Project ID',
        'firebase_storage_bucket' => 'Storage Bucket',
        'firebase_messaging_sender_id' => 'Messaging Sender ID',
        'firebase_app_id' => 'App ID',
    );

    foreach ( $fields as $id => $title ) {
        add_settings_field(
            $id,
            __( $title, 'wordpress' ),
            'firebase_otp_render_field',
            'firebase_otp_pluginPage',
            'firebase_otp_pluginPage_section',
            array('id' => $id)
        );
    }
}

function firebase_otp_render_field($args) {
    $val = get_option( $args['id'] );
    echo '<input type="text" name="' . $args['id'] . '" value="' . esc_attr($val) . '" class="regular-text">';
}

function firebase_otp_settings_section_callback() {
    echo __( 'Enter your Firebase Web App configuration details below. You can find these in the Firebase Console under Project Settings > General > Your apps.', 'wordpress' );
}

function firebase_otp_settings_page() {
    ?>
    <div class="wrap">
        <h2>Firebase OTP Settings</h2>
        <form action="options.php" method="post">
            <?php
            settings_fields( 'firebase_otp_pluginPage' );
            do_settings_sections( 'firebase_otp_pluginPage' );
            submit_button();
            ?>
        </form>
    </div>
    <?php
}
