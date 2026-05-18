<?php
/**
 * Plugin Name: Firebase OTP Login
 * Plugin URI: https://github.com/appcoderikbal/Firebase-otp-login-wordpress-plugin
 * Description: Login to WordPress using Google Firebase Phone Authentication.
 * Version: 1.0.2
 * Author: Ikbal Singh
 * Author URI: https://github.com/appcoderikbal
 * GitHub Plugin URI: https://github.com/appcoderikbal/Firebase-otp-login-wordpress-plugin
 * GitHub Repo: appcoderikbal/Firebase-otp-login-wordpress-plugin
 * Primary Branch: main
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

define( 'FIREBASE_OTP_VERSION', '1.0.2' );
define( 'FIREBASE_OTP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FIREBASE_OTP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Include required files
require_once FIREBASE_OTP_PLUGIN_DIR . 'includes/settings.php';
require_once FIREBASE_OTP_PLUGIN_DIR . 'includes/ajax-handler.php';
require_once FIREBASE_OTP_PLUGIN_DIR . 'includes/class-firebase-otp-updater.php';

// Initialize Updater
if ( is_admin() ) {
    new Firebase_OTP_Updater();
}

// Enqueue scripts and styles
add_action( 'wp_enqueue_scripts', 'firebase_otp_enqueue_scripts' );
function firebase_otp_enqueue_scripts() {
    // Custom Styles
    wp_register_style( 'firebase-otp-style', FIREBASE_OTP_PLUGIN_URL . 'assets/css/style.css', array(), FIREBASE_OTP_VERSION );

    // Intl-Tel-Input (for country codes)
    wp_register_style( 'intl-tel-input', 'https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.19/css/intlTelInput.css' );
    wp_register_script( 'intl-tel-input', 'https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.19/js/intlTelInput.min.js', array(), '17.0.19', true );
    wp_register_script( 'intl-tel-input-utils', 'https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.19/js/utils.js', array(), '17.0.19', true );

    // Firebase App (the core Firebase SDK) is always required and must be listed first
    wp_register_script( 'firebase-app', 'https://www.gstatic.com/firebasejs/8.10.1/firebase-app.js', array(), null, true );
    
    // Add the Firebase products that you want to use
    wp_register_script( 'firebase-auth', 'https://www.gstatic.com/firebasejs/8.10.1/firebase-auth.js', array('firebase-app'), null, true );
    
    // Our custom login script
    wp_register_script( 'firebase-otp-login', FIREBASE_OTP_PLUGIN_URL . 'assets/js/firebase-login.js', array('jquery', 'firebase-app', 'firebase-auth', 'intl-tel-input'), FIREBASE_OTP_VERSION, true );

    $firebase_config = array(
        'apiKey'            => get_option('firebase_api_key'),
        'authDomain'        => get_option('firebase_auth_domain'),
        'projectId'         => get_option('firebase_project_id'),
        'storageBucket'     => get_option('firebase_storage_bucket'),
        'messagingSenderId' => get_option('firebase_messaging_sender_id'),
        'appId'             => get_option('firebase_app_id'),
        'ajax_url'          => admin_url('admin-ajax.php'),
        'nonce'             => wp_create_nonce('firebase_otp_nonce')
    );

    wp_localize_script( 'firebase-otp-login', 'firebase_otp_config', $firebase_config );
}

// Shortcode to display login form
add_shortcode( 'firebase_otp_login', 'firebase_otp_login_shortcode' );
function firebase_otp_login_shortcode() {
    // Enqueue scripts and styles right before rendering the shortcode
    wp_enqueue_style( 'firebase-otp-style' );
    wp_enqueue_style( 'intl-tel-input' );
    wp_enqueue_script( 'intl-tel-input' );
    wp_enqueue_script( 'intl-tel-input-utils' );
    wp_enqueue_script( 'firebase-app' );
    wp_enqueue_script( 'firebase-auth' );
    wp_enqueue_script( 'firebase-otp-login' );
    if ( is_user_logged_in() ) {
        return '<div class="firebase-otp-container success-box"><p>You are already logged in. <a href="' . wp_logout_url( get_permalink() ) . '">Logout</a></p></div>';
    }

    $uid = uniqid('fbotp_');
    
    ob_start();
    ?>
    <div id="<?php echo esc_attr($uid); ?>" class="firebase-otp-container">
        <div class="firebase-otp-header">
            <h2>Secure Login</h2>
            <p>Verify your phone number to continue</p>
        </div>

        <div class="step-1">
            <div class="input-group">
                <label for="phone-number-<?php echo esc_attr($uid); ?>">Phone Number</label>
                <input type="tel" id="phone-number-<?php echo esc_attr($uid); ?>" class="phone-number" placeholder="Enter phone number" required>
            </div>
            <button id="send-otp-btn-<?php echo esc_attr($uid); ?>" class="send-otp-btn">
                <span class="btn-text">Send OTP</span>
                <span class="btn-loader" style="display:none;"></span>
            </button>
            <div id="recaptcha-container-<?php echo esc_attr($uid); ?>" class="recaptcha-container"></div>
        </div>
        
        <div class="step-2" style="display:none;">
            <div class="input-group">
                <label for="otp-code-<?php echo esc_attr($uid); ?>">Verification Code</label>
                <input type="text" id="otp-code-<?php echo esc_attr($uid); ?>" class="otp-code" placeholder="Enter 6-digit OTP" maxlength="6" required>
            </div>
            <button id="verify-otp-btn-<?php echo esc_attr($uid); ?>" class="verify-otp-btn">
                <span class="btn-text">Verify OTP</span>
                <span class="btn-loader" style="display:none;"></span>
            </button>
            <p class="resend-text">Didn't receive code? <a href="#" class="resend-otp">Resend</a></p>
        </div>

        <div class="firebase-otp-message"></div>
    </div>
    <?php
    return ob_get_clean();
}
