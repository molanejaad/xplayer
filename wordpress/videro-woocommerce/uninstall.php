<?php
defined('WP_UNINSTALL_PLUGIN') || exit;

// The keys stay on their orders, so buyers of a shop that installs the plugin again find them.
foreach (['videro_settings', 'videro_account', 'videro_courses', 'videro_waiting', 'videro_flush'] as $option) delete_option($option);
