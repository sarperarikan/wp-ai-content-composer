<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Remove options on uninstall
delete_option( 'wpaic_options' );


