<?php
/**
 * Fires on plugin deletion (not deactivation). Removes the plugin's option
 * and cached update data.
 * The configured HTML files directory and its contents are left untouched.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'flc_file_include_directory' );
delete_site_transient( 'flc_file_include_update_release' );
