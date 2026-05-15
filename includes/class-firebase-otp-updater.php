<?php
/**
 * GitHub Auto-Updater for Firebase OTP Login
 *
 * @package Firebase_OTP_Login
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Firebase_OTP_Updater {

    private $username = 'appcoderikbal';
    private $repo     = 'Firebase-otp-login-wordpress-plugin';
    private $basename;
    private $plugin_file;
    private $cache_key = 'firebase_otp_update_check';

    public function __construct() {
        $this->plugin_file = FIREBASE_OTP_PLUGIN_DIR . 'firebase-otp-login.php';
        $this->basename    = plugin_basename( $this->plugin_file );

        add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'check_for_update' ) );
        add_filter( 'plugins_api', array( $this, 'plugin_info' ), 10, 3 );
        add_filter( 'upgrader_post_install', array( $this, 'post_install' ), 10, 3 );
        add_filter( 'plugin_action_links_' . $this->basename, array( $this, 'add_update_link' ) );
        add_action( 'admin_init', array( $this, 'handle_force_check' ) );
    }

    public function add_update_link( $links ) {
        $update_url = add_query_arg( array( 'firebase_otp_check_update' => 1 ), admin_url( 'plugins.php' ) );
        $links[] = '<a href="' . esc_url( $update_url ) . '" style="color: #0073aa; font-weight: bold;">' . __( 'Check for Update', 'firebase-otp-login' ) . '</a>';
        return $links;
    }

    public function handle_force_check() {
        if ( isset( $_GET['firebase_otp_check_update'] ) ) {
            delete_transient( $this->cache_key );
            delete_site_transient( 'update_plugins' );
            wp_redirect( remove_query_arg( 'firebase_otp_check_update' ) );
            exit;
        }
    }

    private function get_remote_data() {
        $remote_data = get_transient( $this->cache_key );

        if ( false !== $remote_data ) {
            return $remote_data;
        }

        $url = "https://api.github.com/repos/{$this->username}/{$this->repo}/releases/latest";
        $response = wp_remote_get( $url, array(
            'timeout'    => 15,
            'user-agent' => 'Firebase-OTP-Updater',
            'headers'    => array(
                'Accept' => 'application/vnd.github.v3+json',
            ),
        ) );

        if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
            $release = json_decode( wp_remote_retrieve_body( $response ), true );
            if ( ! empty( $release['tag_name'] ) ) {
                $remote_data = array(
                    'version'     => str_replace( 'v', '', $release['tag_name'] ),
                    'download_url'=> $release['zipball_url'],
                    'changelog'   => ! empty( $release['body'] ) ? $release['body'] : 'See GitHub for changelog.',
                    'published'   => $release['published_at'] ?? '',
                );
                set_transient( $this->cache_key, $remote_data, 12 * HOUR_IN_SECONDS );
                return $remote_data;
            }
        }

        return false;
    }

    public function check_for_update( $transient ) {
        if ( empty( $transient->checked ) ) {
            return $transient;
        }

        $remote_data = $this->get_remote_data();

        if ( ! $remote_data || empty( $remote_data['version'] ) ) {
            return $transient;
        }

        $current_version = FIREBASE_OTP_VERSION;
        $remote_version  = $remote_data['version'];

        if ( version_compare( $remote_version, $current_version, '>' ) ) {
            $res              = new stdClass();
            $res->slug        = $this->basename;
            $res->plugin      = $this->basename;
            $res->new_version = $remote_version;
            $res->url         = "https://github.com/{$this->username}/{$this->repo}";
            $res->package     = $remote_data['download_url'];
            $res->tested      = get_bloginfo( 'version' );

            $transient->response[ $this->basename ] = $res;
        }

        return $transient;
    }

    public function plugin_info( $res, $action, $args ) {
        if ( 'plugin_information' !== $action || ! isset( $args->slug ) || $args->slug !== $this->basename ) {
            return $res;
        }

        $remote_data = $this->get_remote_data();

        if ( ! $remote_data ) {
            return $res;
        }

        $res                = new stdClass();
        $res->name          = 'Firebase OTP Login';
        $res->slug          = $this->basename;
        $res->version       = $remote_data['version'];
        $res->tested        = get_bloginfo( 'version' );
        $res->requires      = '5.0';
        $res->requires_php  = '7.4';
        $res->author        = '<a href="https://github.com/appcoderikbal">Ikbal Singh</a>';
        $res->homepage      = "https://github.com/{$this->username}/{$this->repo}";
        $res->download_link = $remote_data['download_url'];
        $res->sections      = array(
            'description' => 'Login to WordPress using Google Firebase Phone Authentication.',
            'changelog'   => nl2br( esc_html( $remote_data['changelog'] ) ),
        );

        return $res;
    }

    public function post_install( $response, $hook_extra, $result ) {
        if ( ! isset( $hook_extra['plugin'] ) || $hook_extra['plugin'] !== $this->basename ) {
            return $result;
        }

        global $wp_filesystem;
        $plugin_dir = WP_PLUGIN_DIR . '/' . dirname( $this->basename );
        $wp_filesystem->move( $result['destination'], $plugin_dir );
        $result['destination'] = $plugin_dir;

        activate_plugin( $this->basename );

        return $result;
    }
}
