<?php
/**
 * Plugin Name:       C1PH Registration
 * Description:       All-in-one event registration for LEVEL XIV: C1PH 2027 Year Starter. Registration form, thank-you page, confirmation email, open/closed switch, and an admin list with CSV export.
 * Version:           1.5.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            TeamAsia
 * Text Domain:       c1ph-registration
 * License:           GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'C1PH_REG_VERSION', '1.5.2' );
define( 'C1PH_REG_FILE', __FILE__ );
define( 'C1PH_REG_DIR', plugin_dir_path( __FILE__ ) );
define( 'C1PH_REG_URL', plugin_dir_url( __FILE__ ) );

require_once C1PH_REG_DIR . 'includes/class-c1ph-db.php';
require_once C1PH_REG_DIR . 'includes/class-c1ph-settings.php';
require_once C1PH_REG_DIR . 'includes/class-c1ph-qr.php';
require_once C1PH_REG_DIR . 'includes/class-c1ph-mailer.php';
require_once C1PH_REG_DIR . 'includes/class-c1ph-recaptcha.php';
require_once C1PH_REG_DIR . 'includes/class-c1ph-form.php';
require_once C1PH_REG_DIR . 'includes/class-c1ph-ticket.php';
require_once C1PH_REG_DIR . 'includes/class-c1ph-privacy.php';
require_once C1PH_REG_DIR . 'includes/class-c1ph-admin.php';

register_activation_hook( __FILE__, array( 'C1PH_DB', 'install' ) );

add_action(
	'plugins_loaded',
	function () {
		// Run table upgrades after a Git deploy, which does not fire the activation hook.
		C1PH_DB::maybe_upgrade();
		C1PH_Settings::migrate();

		C1PH_Form::init();
		C1PH_Ticket::init();
		C1PH_Privacy::init();

		if ( is_admin() ) {
			C1PH_Admin::init();
		}
	}
);
