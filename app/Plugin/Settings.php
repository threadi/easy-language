<?php
/**
 * File to handle plugin-settings.
 *
 * @package easy-language
 */

namespace easyLanguage\Plugin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyLanguage\Dependencies\easyTransientsForWordPress\Transients;
use easyLanguage\EasyLanguage\Tables\Texts_In_Use_Table;
use easyLanguage\EasyLanguage\Tables\Texts_To_Simplify_Table;
use easyLanguage\Plugin\Tables\Language_Icons_Table;
use easyLanguage\Plugin\Tables\Log_Api_Table;
use easyLanguage\Plugin\Tables\Log_Table;
use easySettingsForWordPress\Fields\Button;
use easySettingsForWordPress\Fields\Checkbox;
use easySettingsForWordPress\Fields\Number;
use easySettingsForWordPress\Fields\Cards;
use easySettingsForWordPress\Fields\Select;
use easySettingsForWordPress\Page;

/**
 * Object to handle settings.
 */
class Settings {
	/**
	 * The settings object.
	 *
	 * @var ?\easySettingsForWordPress\Settings
	 */
	private ?\easySettingsForWordPress\Settings $settings_obj = null;

	/**
	 * Marker whether the settings have already been added in this request.
	 *
	 * @var bool
	 */
	private bool $settings_added = false;

	/**
	 * Instance of this object.
	 *
	 * @var ?Settings
	 */
	private static ?Settings $instance = null;

	/**
	 * Constructor for Settings-Handler.
	 */
	private function __construct() {}

	/**
	 * Prevent cloning of this object.
	 *
	 * @return void
	 */
	private function __clone() {}

	/**
	 * Return the instance of this Singleton object.
	 */
	public static function get_instance(): Settings {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize the settings.
	 *
	 * @return void
	 */
	public function init(): void {
		// set all settings for this plugin.
		add_action( 'init', array( $this, 'add_the_settings' ) );

		// create the descriptions of the APIs again after the complete initialization.
		add_action( 'admin_init', array( $this, 'refresh_api_options' ) );

		// misc.
		add_action( 'admin_action_easy_language_reset', array( $this, 'reset_plugin_by_request' ) );
	}

	/**
	 * Define the main settings for this plugin.
	 *
	 * @return void
	 */
	public function add_the_settings(): void {
		// bail if the settings have already been added in this request.
		if ( $this->settings_added ) {
			return;
		}

		// mark the settings as added.
		$this->settings_added = true;

		/**
		 * Configure the basic settings object.
		 */
		$settings_obj = $this->get_settings_object();
		$settings_obj->set_slug( 'easy_language' );
		$settings_obj->set_plugin_slug( EASY_LANGUAGE );
		$settings_obj->set_menu_title( _x( 'Easy Language', 'settings menu title', 'easy-language' ) );
		$settings_obj->set_title( __( 'Easy Language Settings', 'easy-language' ) );
		$settings_obj->set_menu_slug( $this->get_menu_slug() );
		$settings_obj->set_menu_parent_slug( $this->get_php_page() );
		$settings_obj->show_settings_link_in_plugin_list( true );
		$settings_obj->set_translations(
			array(
				'title_settings_import_file_missing' => __( 'A required file is missing', 'easy-language' ),
				'text_settings_import_file_missing'  => __( 'Please choose a JSON-file with settings to import.', 'easy-language' ),
				'lbl_ok'                             => __( 'OK', 'easy-language' ),
				'lbl_cancel'                         => __( 'Cancel', 'easy-language' ),
				'import_title'                       => __( 'Import settings', 'easy-language' ),
				'dialog_import_title'                => __( 'Import plugin settings', 'easy-language' ),
				'dialog_import_text'                 => __( 'Click on the button below to chose your JSON-file with the settings.', 'easy-language' ),
				'dialog_import_button'               => __( 'Import now', 'easy-language' ),
				'dialog_import_error_title'          => __( 'Error during import', 'easy-language' ),
				'dialog_import_error_text'           => __( 'The file could not be imported!', 'easy-language' ),
				'dialog_import_error_no_file'        => __( 'No file was uploaded.', 'easy-language' ),
				'dialog_import_error_no_size'        => __( 'The uploaded file is no size.', 'easy-language' ),
				'dialog_import_error_no_json'        => __( 'The uploaded file is not a valid JSON-file.', 'easy-language' ),
				'dialog_import_error_no_json_ext'    => __( 'The uploaded file does not have the file extension <i>.json</i>.', 'easy-language' ),
				'dialog_import_error_not_saved'      => __( 'The uploaded file could not be saved. Contact your hoster about this problem.', 'easy-language' ),
				'dialog_import_error_not_our_json'   => __( 'The uploaded file is not a valid JSON-file with settings for this plugin.', 'easy-language' ),
				'dialog_import_success_title'        => __( 'Settings have been imported', 'easy-language' ),
				'dialog_import_success_text'         => __( 'Import has been run successfully.', 'easy-language' ),
				'dialog_import_success_text_2'       => __( 'The new settings are now active. Click on the button below to reload the page and see the settings.', 'easy-language' ),
				'export_title'                       => __( 'Export settings', 'easy-language' ),
				'dialog_export_title'                => __( 'Export plugin settings', 'easy-language' ),
				'dialog_export_text'                 => __( 'Click on the button below to export the actual settings.', 'easy-language' ),
				'dialog_export_text_2'               => __( 'You can import this JSON-file in other projects using this WordPress plugin or theme.', 'easy-language' ),
				'dialog_export_button'               => __( 'Export now', 'easy-language' ),
				'table_options'                      => __( 'Options', 'easy-language' ),
				'table_entry'                        => __( 'Entry', 'easy-language' ),
				'table_no_entries'                   => __( 'No entries found.', 'easy-language' ),
				'plugin_settings_title'              => __( 'Settings', 'easy-language' ),
				'file_add_file'                      => __( 'Add file', 'easy-language' ),
				'file_choose_file'                   => __( 'Choose file', 'easy-language' ),
				'file_choose_image'                  => __( 'Upload or choose image', 'easy-language' ),
				'drag_n_drop'                        => __( 'Hold to drag & drop', 'easy-language' ),
			)
		);
		$settings_obj->set_view( $this->get_view() );

		/**
		 * Get the settings page.
		 */
		$settings_page = $settings_obj->get_page( $this->get_menu_slug() );
		if ( ! $settings_page instanceof Page ) {
			return;
		}

		/**
		 * Configure all tabs for this object.
		 */
		// the API tab.
		$api_tab = $settings_page->add_tab( 'basic', 10 );
		$api_tab->set_title( __( 'API', 'easy-language' ) );
		$settings_page->set_default_tab( $api_tab );

		// the advanced tab.
		$advanced_tab = $settings_page->add_tab( 'advanced', 60 );
		$advanced_tab->set_title( __( 'Advanced settings', 'easy-language' ) );

		// the simplified texts tab.
		$simplified_texts_tab = $settings_page->add_tab( 'simplified_texts', 40 );
		$simplified_texts_tab->set_title( __( 'Simplified texts', 'easy-language' ) );
		$simplified_texts_tab->set_hide_save( true );

		// the API logs tab.
		$api_logs_tab = $settings_page->add_tab( 'api_logs', 70 );
		$api_logs_tab->set_title( __( 'API Logs', 'easy-language' ) );

		// the icon tab.
		$icons_tab = $settings_page->add_tab( 'icons', 50 );
		$icons_tab->set_title( __( 'Icons', 'easy-language' ) );

		// the log tab.
		$logs_tab = $settings_page->add_tab( 'logs', 80 );
		$logs_tab->set_title( __( 'Logs', 'easy-language' ) );

		// the help tab.
		$help_tab = $settings_page->add_tab( 'help', 1000 );
		$help_tab->set_title( __( 'Need help?', 'easy-language' ) );
		$help_tab->set_url( Helper::get_plugin_support_url() );
		$help_tab->set_tab_class( 'easy-language-help-tab' );
		$help_tab->set_url_target( '_blank' );

		/**
		 * Add sub-tab for simplified texts.
		 */
		// tab for text in use.
		$simplified_texts_in_use_tab = $simplified_texts_tab->add_tab( 'simplified_texts_in_use', 10 );
		$simplified_texts_in_use_tab->set_title( __( 'Simplified texts in use', 'easy-language' ) );
		$simplified_texts_in_use_tab->set_callback( array( $this, 'render_simplified_texts_in_use' ) );
		$simplified_texts_in_use_tab->set_hide_save( true );
		$simplified_texts_tab->set_default_tab( $simplified_texts_in_use_tab );

		// tab for texts to simplify.
		$simplified_texts_to_simplify_use_tab = $simplified_texts_tab->add_tab( 'simplified_texts_to_simplify', 10 );
		$simplified_texts_to_simplify_use_tab->set_title( __( 'Texts to simplify', 'easy-language' ) );
		$simplified_texts_to_simplify_use_tab->set_callback( array( $this, 'render_simplified_texts_to_simplify' ) );
		$simplified_texts_to_simplify_use_tab->set_hide_save( true );

		/**
		 * Configure all sections for this object.
		 */
		// the API section.
		$api_tab_main = $api_tab->add_section( 'api', 10 );
		$api_tab_main->set_setting( $settings_obj );
		$api_tab_main->set_callback( array( $this, 'get_api_select_description' ) );

		// the advanced section.
		$advanced_tab_main = $advanced_tab->add_section( 'advanced_main', 10 );
		$advanced_tab_main->set_title( __( 'Advanced settings', 'easy-language' ) );
		$advanced_tab_main->set_setting( $settings_obj );

		// the API logs section.
		$api_logs_tab_main = $api_logs_tab->add_section( 'api_logs_main', 10 );
		$api_logs_tab_main->set_callback( array( $this, 'render_api_logs' ) );
		$api_logs_tab_main->set_setting( $settings_obj );

		// the icons section.
		$icons_tab_main = $icons_tab->add_section( 'icons_main', 10 );
		$icons_tab_main->set_callback( array( $this, 'render_icons' ) );
		$icons_tab_main->set_setting( $settings_obj );

		// the icons settings section.
		$icons_tab_settings = $icons_tab->add_section( 'icons_settings', 20 );
		$icons_tab_settings->set_title( __( 'Settings for icons', 'easy-language' ) );
		$icons_tab_settings->set_setting( $settings_obj );

		// the icons section.
		$logs_tab_main = $logs_tab->add_section( 'logs_main', 10 );
		$logs_tab_main->set_callback( array( $this, 'render_logs' ) );
		$logs_tab_main->set_setting( $settings_obj );

		/**
		 * Configure all settings for this object.
		 */
		// get the list of supported APIs.
		$apis = $this->get_api_options();

		// add setting.
		$setting = $settings_obj->add_setting( 'easy_language_api' );
		$setting->set_section( $api_tab_main );
		$setting->set_show_in_rest( true );
		$setting->set_type( 'string' );
		$setting->set_default( 'summ_ai' );
		$setting->set_save_callback( array( $this, 'save_api' ) );
		$setting->set_reload_on_save( true );
		$field = new Cards( $settings_obj );
		$field->set_title( __( 'Select your API', 'easy-language' ) );
		$field->set_columns( 3 );
		$field->set_options( $apis ); // @phpstan-ignore argument.type
		$field->set_sanitize_callback( array( self::get_instance(), 'sanitize_api' ) );
		$setting->set_field( $field );

		// add setting.
		$setting = $settings_obj->add_setting( 'easy_language_switcher_icon_size' );
		$setting->set_section( $icons_tab_settings );
		$setting->set_show_in_rest( true );
		$setting->set_type( 'integer' );
		$setting->set_default( 0 );
		$field = new Number( $settings_obj );
		$field->set_title( __( 'Default size of icons in language switchers', 'easy-language' ) );
		$field->set_description( __( 'Size in pixels. Used by all language switchers which do not have an own icon size. Set to 0 to keep the size of the icons as before.', 'easy-language' ) );
		$field->set_min( 0 );
		$field->set_max( 512 );
		$field->set_step( 1 );
		$setting->set_field( $field );

		// add setting.
		$setting = $settings_obj->add_setting( 'easy_language_log_max_age' );
		$setting->set_section( $advanced_tab_main );
		$setting->set_show_in_rest( true );
		$setting->set_type( 'integer' );
		$setting->set_default( 50 );
		$field = new Number( $settings_obj );
		$field->set_title( __( 'Set max age for log entries', 'easy-language' ) );
		$field->set_description( __( 'Older log-entries will be deleted automatically.', 'easy-language' ) );
		$field->set_min( 1 );
		$field->set_step( 1 );
		$setting->set_field( $field );

		// add setting.
		$setting = $settings_obj->add_setting( 'easy_language_api_timeout' );
		$setting->set_section( $advanced_tab_main );
		$setting->set_show_in_rest( true );
		$setting->set_type( 'integer' );
		$setting->set_default( 60 );
		$field = new Number( $settings_obj );
		$field->set_title( __( 'Timeout for API-requests', 'easy-language' ) );
		$field->set_description( __( 'This value is in seconds. If you get a timeout from an API try to set this to a higher value.', 'easy-language' ) );
		$setting->set_field( $field );

		// add setting.
		$setting = $settings_obj->add_setting( 'easy_language_api_text_limit_per_process' );
		$setting->set_section( $advanced_tab_main );
		$setting->set_show_in_rest( true );
		$setting->set_type( 'integer' );
		$setting->set_default( 1 );
		$field = new Number( $settings_obj );
		$field->set_title( __( 'Simplifications per AJAX-request', 'easy-language' ) );
		$field->set_description( __( 'This number of simplifications is carried out per run on an API.', 'easy-language' ) );
		$setting->set_field( $field );

		// add setting.
		$setting = $settings_obj->add_setting( 'easy_language_delete_unused_simplifications' );
		$setting->set_section( $advanced_tab_main );
		$setting->set_show_in_rest( true );
		$setting->set_default( 1 );
		$field = new Checkbox( $settings_obj );
		$field->set_title( __( 'Delete unused simplified texts', 'easy-language' ) );
		$field->set_description( __( 'If this is enabled, any unused simplified texts will be deleted. To simplify the same text again, a new request must be sent to the API you are using, at the expense of your quota.<br>If disabled all simplified texts will be hold in your database. This could be at the expense of the size and performance of your database.', 'easy-language' ) );
		$setting->set_field( $field );

		// create dialog to start deletion.
		$dialog_config = array(
			'hide_title' => true,
			'texts'      => array(
				'<p><strong>' . __( 'Do you really want to delete all simplifications?', 'easy-language' ) . '</strong></p>',
			),
			'buttons'    => array(
				array(
					'action'  => 'easy_language_start_data_deletion();',
					'variant' => 'primary',
					'text'    => __( 'Yes', 'easy-language' ),
				),
				array(
					'action'  => 'closeDialog();',
					'variant' => 'primary',
					'text'    => __( 'No', 'easy-language' ),
				),
			),
		);

		// add setting.
		$setting = $settings_obj->add_setting( 'easy_language_delete_data' );
		$setting->set_section( $advanced_tab_main );
		$setting->set_show_in_rest( false );
		$setting->prevent_export( true );
		$field = new Button( $settings_obj );
		$field->set_title( __( 'Delete ALL simplified texts', 'easy-language' ) );
		$field->set_description( __( 'After click on this button all simplified data will be deleted. Your contents will not be changed..', 'easy-language' ) );
		$field->set_button_title( __( 'Delete now', 'easy-language' ) );
		$field->set_button_url( '#' );
		$field->add_class( 'easy-dialog-for-wordpress' );
		$field->add_data( 'dialog', Helper::get_json( $dialog_config ) );
		$setting->set_field( $field );

		// add setting.
		$setting = $settings_obj->add_setting( 'easy_language_reset_intro' );
		$setting->set_section( $advanced_tab_main );
		$setting->set_show_in_rest( false );
		$setting->prevent_export( true );
		$field = new Button( $settings_obj );
		$field->set_title( __( 'Plugin Intro', 'easy-language' ) );
		$field->set_description( __( 'After click on this button the intro for this plugin will be re-initialized.', 'easy-language' ) );
		$field->set_button_title( __( 'Reset Intro', 'easy-language' ) );
		$field->set_button_url( '#' );
		$field->add_class( 'easy-language-reset-intro' );
		$setting->set_field( $field );

		// add setting.
		$setting = $settings_obj->add_setting( 'easy_language_debug_mode' );
		$setting->set_section( $advanced_tab_main );
		$setting->set_show_in_rest( true );
		$setting->set_default( 0 );
		$field = new Checkbox( $settings_obj );
		$field->set_title( __( 'Debug-Mode', 'easy-language' ) );
		$field->set_description( __( 'If enabled the plugin will log every API action.', 'easy-language' ) );
		$setting->set_field( $field );

		// add setting.
		$setting = $settings_obj->add_setting( 'easy_language_settings_view' );
		$setting->set_section( $advanced_tab_main );
		$setting->set_show_in_rest( true );
		$setting->set_type( 'string' );
		$setting->set_default( 'dataview' );
		$setting->set_reload_on_save( true );
		$field = new Select( $settings_obj );
		$field->set_title( __( 'View of the settings', 'easy-language' ) );
		$field->set_description( __( 'Choose how these settings are shown. The page is loaded again after saving.', 'easy-language' ) );
		$field->set_options( $this->get_views() );
		$setting->set_field( $field );

		// create reset URL.
		$reset_url = add_query_arg(
			array(
				'action' => 'easy_language_reset',
				'nonce'  => wp_create_nonce( 'easy-language-reset' ),
			),
			get_admin_url() . 'admin.php'
		);

		// create the dialog.
		$reset_dialog = array(
			'title'   => __( 'Reset plugin', 'easy-language' ),
			'texts'   => array(
				'<p><strong>' . __( 'Do you really want to reset any settings and data for the plugin Easy Language?', 'easy-language' ) . '</strong></p>',
				'<p>' . __( 'This will not only reset all settings, but also remove all simplifications.', 'easy-language' ) . '</p>',
				'<p>' . __( 'You can then setup the plugin again.', 'easy-language' ) . '</p>',
				'<p><strong>' . __( 'We recommend creating a backup before resetting the plugin.', 'easy-language' ) . '</strong></p>',
			),
			'buttons' => array(
				array(
					'action'  => 'location.href="' . $reset_url . '";',
					'variant' => 'primary',
					'text'    => __( 'Yes, reset it', 'easy-language' ),
				),
				array(
					'action'  => 'closeDialog();',
					'variant' => 'primary',
					'text'    => __( 'Cancel', 'easy-language' ),
				),
			),
		);

		// the advanced plugin-handling section.
		$advanced_plugin = $advanced_tab->add_section( 'settings_section_advanced_plugin', 10 );
		$advanced_plugin->set_title( __( 'Plugin handling', 'easy-language' ) );
		$advanced_plugin->set_setting( $settings_obj );

		// create import dialog.
		$dialog = array(
			'title'   => __( 'Import settings', 'easy-language' ),
			'texts'   => array(
				'<p><strong>' . __( 'Choose the JSON-file with the settings.', 'easy-language' ) . '</strong></p>',
				'<input type="file" accept="application/json" name="import_settings_file" id="import_settings_file">',
			),
			'buttons' => array(
				array(
					'action'  => 'settings_import_file();',
					'variant' => 'primary',
					'text'    => __( 'Import now', 'easy-language' ),
				),
				array(
					'action'  => 'closeDialog();',
					'variant' => 'secondary',
					'text'    => __( 'Cancel', 'easy-language' ),
				),
			),
		);

		// add setting.
		$setting = $this->get_settings_object()->add_setting( 'import_settings' );
		$setting->set_section( $advanced_plugin );
		$setting->set_autoload( false );
		$setting->prevent_export( true );
		$field = new Button( $this->get_settings_object() );
		$field->set_title( __( 'Import', 'easy-language' ) );
		$field->set_button_title( __( 'Import now', 'easy-language' ) );
		$field->add_class( 'easy-dialog-for-wordpress' );
		$field->set_custom_attributes( array( 'data-dialog' => (string) wp_json_encode( $dialog ) ) );
		$setting->set_field( $field );

		// create export dialog.
		$dialog = array(
			'title'   => __( 'Export settings', 'easy-language' ),
			'texts'   => array(
				'<p><strong>' . __( 'Click on the following button to download the settings as JSON-file.', 'easy-language' ) . '</strong></p>',
				'<p>' . __( 'You can import this JSON-file in other projects using this WordPress plugin or theme.', 'easy-language' ) . '</p>',
			),
			'buttons' => array(
				array(
					'action'  => 'closeDialog();location.href="' . $this->get_settings_object()->get_export_obj()->get_download_url() . '";',
					'variant' => 'primary',
					'text'    => __( 'Export now', 'easy-language' ),
				),
				array(
					'action'  => 'closeDialog();',
					'variant' => 'secondary',
					'text'    => __( 'Cancel', 'easy-language' ),
				),
			),
		);

		// add setting.
		$setting = $this->get_settings_object()->add_setting( 'export_settings' );
		$setting->set_section( $advanced_plugin );
		$setting->set_autoload( false );
		$setting->prevent_export( true );
		$field = new Button( $this->get_settings_object() );
		$field->set_title( __( 'Export', 'easy-language' ) );
		$field->set_button_title( __( 'Export now', 'easy-language' ) );
		$field->set_button_url( $this->get_settings_object()->get_export_obj()->get_download_url() );
		$field->add_class( 'easy-dialog-for-wordpress' );
		$field->set_custom_attributes( array( 'data-dialog' => (string) wp_json_encode( $dialog ) ) );
		$setting->set_field( $field );
		// add setting.
		$setting = $settings_obj->add_setting( 'easyLanguageReset' );
		$setting->set_section( $advanced_plugin );
		$setting->prevent_export( true );
		$field = new Button( $settings_obj );
		$field->set_title( __( 'Reset plugin', 'easy-language' ) );
		$field->set_button_title( __( 'Reset plugin', 'easy-language' ) );
		$field->set_button_url( $reset_url );
		$field->add_data( 'dialog', Helper::get_json( $reset_dialog ) );
		$field->add_class( 'easy-dialog-for-wordpress' );
		$setting->set_field( $field );

		// create a hidden page for hidden settings.
		$hidden_page = $settings_obj->add_page( 'hidden_page' );

		// create a hidden tab on this page.
		$hidden_tab = $hidden_page->add_tab( 'hidden_tab', 10 );

		// the hidden section for any not visible settings.
		$hidden = $hidden_tab->add_section( 'hidden_section', 20 );
		$hidden->set_setting( $settings_obj );

		// initialize the settings.
		$settings_obj->init();
	}

	/**
	 * Return the possible views for the settings.
	 *
	 * @return array<string,string>
	 */
	public function get_views(): array {
		return array(
			'dataview' => __( 'Modern view', 'easy-language' ),
			'classic'  => __( 'Classic view', 'easy-language' ),
		);
	}

	/**
	 * Return the view to use for the settings: the modern view (DataView) is used, unless the classic view is chosen.
	 *
	 * @return string
	 */
	public function get_view(): string {
		// get the setting.
		$view = get_option( 'easy_language_settings_view', 'dataview' );

		// use the default for unknown values.
		if ( ! is_string( $view ) || ! isset( $this->get_views()[ $view ] ) ) {
			return 'dataview';
		}

		// return the chosen view.
		return $view;
	}

	/**
	 * Return the options for the choice of the API: each API is shown as card.
	 *
	 * @return array<string,array<string,string|bool>>
	 */
	public function get_api_options(): array {
		// get the active API object.
		$active_api_obj = Apis::get_instance()->get_active_api();

		// get the list of supported APIs.
		$apis = array();
		foreach ( Apis::get_instance()->get_available_apis() as $api_obj ) {
			$apis[ $api_obj->get_name() ] = array(
				'label'       => $api_obj->get_title(),
				'description' => $api_obj->get_description(),
				'icon'        => $api_obj->get_logo_url(),
				'badge'       => $active_api_obj && $api_obj->get_name() === $active_api_obj->get_name() ? __( 'Active', 'easy-language' ) : '',
				// APIs which could not be used (e.g. the API via WordPress connectors without a connector) could not be chosen.
				'disabled'    => method_exists( $api_obj, 'is_available' ) && ! $api_obj->is_available(),
			);
		}

		// return the list.
		return $apis;
	}

	/**
	 * Create the descriptions of the APIs again after the complete initialization of WordPress.
	 *
	 * The settings are added on "init" with priority 10. At this time, WordPress has not yet passed the
	 * API keys of its connectors to its AI client (this happens on "init" with priority 20), so the state
	 * of APIs depending on them (like the API via WordPress connectors) would be wrong.
	 *
	 * @return void
	 */
	public function refresh_api_options(): void {
		// get the setting.
		$setting = $this->get_settings_object()->get_setting( 'easy_language_api' );

		// bail if the setting is not available.
		if ( ! $setting instanceof \easySettingsForWordPress\Setting ) {
			return;
		}

		// get the field.
		$field = $setting->get_field();

		// bail if the field is not the cards field.
		if ( ! $field instanceof Cards ) {
			return;
		}

		// set the actual descriptions.
		$field->set_options( $this->get_api_options() );  // @phpstan-ignore argument.type
	}

	/**
	 * Validate the chosen API.
	 *
	 * @param string $value The internal name of the chosen API.
	 *
	 * @return string
	 * @noinspection PhpUnused
	 */
	public function save_api( string $value ): string {
		// get the new post-state for objects of the former API.
		$post_state = get_option( 'easy_language_state_on_api_change', 'draft' );

		// get the actual API.
		$api = Apis::get_instance()->get_api_by_name( get_option( 'easy_language_api', '' ) );

		// if the actual API is not the new API and changing post-state is not disabled, go further.
		if ( 'disabled' !== $post_state && $api && $value !== $api->get_name() ) {
			// get the simplified objects of the former API (all of them).
			$post_type_objects = $api->get_simplified_post_type_objects();

			// loop through the object and change their state.
			foreach ( $post_type_objects as $post_type_object_id ) {
				// save the previous state.
				update_post_meta( $post_type_object_id, 'easy_language_simplification_state_changed_from', get_post_status( $post_type_object_id ) );

				// update object.
				$array = array(
					'ID'          => $post_type_object_id,
					'post_status' => $post_state,
				);
				wp_update_post( $array );
			}
		}

		// get the new API.
		$new_api = Apis::get_instance()->get_api_by_name( $value );

		// Remove intro-hint if it is enabled.
		if ( 1 === absint( get_option( 'easy_language_intro_step_2', 0 ) ) ) {
			delete_option( 'easy_language_intro_step_2' );
		}

		// Check if API has been saved first time and the new API is already configured (or no configuration at all),
		// to show intro part 2.
		if ( $new_api && ! get_option( 'easy_language_intro_step_2' ) && ( false !== $new_api->is_configured() || false === $new_api->has_settings() ) ) {
			update_option( 'easy_language_intro_step_2', 1 );
		}

		// if the new API is valid and setting has been changed.
		if ( $new_api && $api && $api->get_name() !== $new_api->get_name() ) {
			// get the simplified objects of the new API (all of them).
			$post_type_objects = $new_api->get_simplified_post_type_objects();

			// loop through the object and change their to its previous state.
			foreach ( $post_type_objects as $post_type_object_id ) {
				// bail if no ID is given.
				if ( $post_type_object_id <= 0 ) {
					continue;
				}

				// get the previous state.
				$new_post_state = get_post_meta( $post_type_object_id, 'easy_language_simplification_state_changed_from', true );

				// update object, if the previous state is a known post state.
				if ( is_string( $new_post_state ) && ! empty( $new_post_state ) && get_post_status_object( $new_post_state ) ) {
					$array = array(
						'ID'          => $post_type_object_id,
						'post_status' => $new_post_state,
					);
					wp_update_post( $array );
				}

				// delete the setting for the previous state.
				delete_post_meta( $post_type_object_id, 'easy_language_simplification_state_changed_from' );
			}

			// Enable a hint if the user has not configured the new API yet and if this API has no translation-objects.
			if ( empty( $post_type_objects ) && false === $new_api->is_configured() ) {
				$links              = '';
				$post_type_settings = \easyLanguage\Plugin\Init::get_instance()->get_post_type_settings();
				$post_types         = \easyLanguage\EasyLanguage\Init::get_instance()->get_supported_post_types();
				$post_types_count   = count( $post_types );
				$post_types_counter = 0;
				foreach ( $post_types as $post_type => $enabled ) {
					// bail if no settings for this post type are known.
					if ( ! isset( $post_type_settings[ $post_type ] ) ) {
						continue;
					}

					if ( ( $post_types_count - 1 ) === $post_types_counter ) {
						$links .= ' ' . esc_html__( 'and', 'easy-language' ) . ' ';
					}
					$links .= '<a href="' . esc_url( $post_type_settings[ $post_type ]['admin_edit_url'] ) . '">' . $post_type_settings[ $post_type ]['label_plural'] . '</a>';
					++$post_types_counter;
				}
				$transient_obj = Transients::get_instance()->add();
				$transient_obj->set_dismissible_days( 90 );
				$transient_obj->set_name( 'easy_language_api_changed' );
				if ( $transient_obj->is_set() ) {
					$transient_obj->delete();
				}
				if ( $new_api->has_settings() ) {
					/* translators: %1$s will be replaced by the name of the active API, %2%s will be replaced by the settings-URL for this API, %3$s will be replaced by list of post-types and their links in wp-admin. */
					$transient_obj->set_message( sprintf( __( '<strong>You have activated %1$s as API to simplify your texts.</strong> Please check now the <a href="%2$s">API-settings</a> before you could use %1$s.', 'easy-language' ), esc_html( $new_api->get_title() ), esc_url( $new_api->get_settings_url() ) ) );
				} else {
					/* translators: %1$s will be replaced by the name of the active API, %2$s will be replaced by list of post-types and their links in wp-admin. */
					$transient_obj->set_message( sprintf( __( '<strong>You have activated %1$s as API to simplify your texts.</strong> Go now to your %2$s and simplify them with %1$s.', 'easy-language' ), esc_html( $new_api->get_title() ), wp_kses_post( $links ) ) );
				}
				$transient_obj->set_type( 'hint' );
				$transient_obj->save();
			} else {
				// delete API-settings hint.
				Transients::get_instance()->get_transient_by_name( 'easy_language_api_changed' )->delete();
			}
		}

		// return the chosen api-name.
		return $value;
	}

	/**
	 * Render the API logs as table.
	 *
	 * @return void
	 */
	public function render_api_logs(): void {
		?>
			<h2><?php echo esc_html__( 'API Logs', 'easy-language' ); ?></h2>
		<?php
		$log_table = new Log_Api_Table();
		$log_table->prepare_items();
		$log_table->views();
		$log_table->display();
	}

	/**
	 * Render the icons as table.
	 *
	 * @return void
	 */
	public function render_icons(): void {
		?>
			<h2><?php echo esc_html__( 'Icons for languages', 'easy-language' ); ?></h2>
			<p><?php echo esc_html__( 'Manage the icons used by the language-switcher in the frontend of your website.', 'easy-language' ); ?></p>
		<?php
		$log = new Language_Icons_Table();
		$log->prepare_items();
		$log->display();
	}

	/**
	 * Render the logs as table.
	 *
	 * @return void
	 */
	public function render_logs(): void {
		?>
			<h2><?php echo esc_html__( 'General Logs', 'easy-language' ); ?></h2>
		<?php
		$log = new Log_Table();
		$log->prepare_items();
		$log->views();
		$log->display();
	}

	/**
	 * Render tab for simplified texts in use.
	 *
	 * @return void
	 */
	public function render_simplified_texts_in_use(): void {
		?>
		<h2><?php echo esc_html__( 'Simplified texts in use', 'easy-language' ); ?></h2>
		<p><?php echo esc_html__( 'This table contains all simplified texts. The original texts will not be simplified a second time.', 'easy-language' ); ?></p>
		<?php
		$simplifications_table = new Texts_In_Use_Table();
		$simplifications_table->prepare_items();
		$simplifications_table->views();
		$simplifications_table->display();
	}

	/**
	 * Render tab for texts to simplify.
	 *
	 * @return void
	 */
	public function render_simplified_texts_to_simplify(): void {
		// get API-object.
		$api_obj = Apis::get_instance()->get_active_api();

		// show hint if not API is active.
		if ( false === $api_obj ) {
			?>
			<h2><?php echo esc_html__( 'Texts to simplify', 'easy-language' ); ?></h2><p><?php echo esc_html__( 'No API active which could simplify texts.', 'easy-language' ); ?></p>
			<?php
			return;
		}

		?>
		<h2><?php echo esc_html__( 'Texts to simplify', 'easy-language' ); ?></h2>
		<p>
			<?php
			/* translators: %1$s will be replaced by the API title */
			echo esc_html( sprintf( __( 'This table contains texts which will be simplified via %1$s. They are processed by a background-process.', 'easy-language' ), esc_html( $api_obj->get_title() ) ) );
			?>
		</p>
		<?php
		$simplifications_table = new Texts_To_Simplify_Table();
		$simplifications_table->prepare_items();
		$simplifications_table->views();
		$simplifications_table->display();
	}

	/**
	 * Validate multiple checkboxes.
	 *
	 * @param array<string,mixed>|null $values The list of values.
	 *
	 * @return array<string,mixed>|null
	 */
	public function sanitize_checkboxes( ?array $values ): ?array {
		if ( ! is_array( $values ) ) {
			return $values;
		}
		foreach ( $values as $key => $value ) {
			if ( empty( $value ) ) {
				unset( $values[ $key ] );
			}
		}
		return $values;
	}

	/**
	 * Reset the plugin by request.
	 *
	 * @return void
	 */
	public function reset_plugin_by_request(): void {
		// check nonce.
		check_admin_referer( 'easy-language-reset', 'nonce' );

		// bail if capability is not granted.
		if ( ! current_user_can( self::get_instance()->get_settings_object()->get_capability() ) ) {
			// redirect user.
			wp_safe_redirect( Helper::get_referer_url() );
			exit;
		}

		// uninstall all (only in the actual site of a multisite).
		Uninstall::get_instance()->run();

		$options = array();
		/**
		 * Run additional tasks for uninstallation.
		 *
		 * @since 2.3.0 Available since 2.3.0.
		 *
		 * @param array<string,string> $options Options used to call this command.
		 */
		do_action( 'easy_language_uninstaller', $options );

		// run installer tasks (only in the actual site of a multisite).
		Installer::get_instance()->activation();

		/**
		 * Run additional tasks for installation.
		 *
		 * @since 2.3.0 Available since 2.3.0.
		 */
		do_action( 'easy_language_installer' );

		// forward user to dashboard.
		wp_safe_redirect( get_admin_url() );
		exit;
	}

	/**
	 * Show the description to select an API.
	 *
	 * @return void
	 */
	public function get_api_select_description(): void {
		echo '<h2>' . esc_html__( 'Select your API', 'easy-language' ) . '</h2>';
		echo '<p>' . esc_html__( 'Please choose the API you want to use to simplify texts your website.', 'easy-language' ) . '</p>';
	}

	/**
	 * Sanitize the API setting.
	 *
	 * @param string|null $value The settings value.
	 *
	 * @return string
	 */
	public function sanitize_radio_as_string( ?string $value ): string {
		return (string) $value;
	}

	/**
	 * Sanitize the chosen API: only names of available APIs are allowed.
	 *
	 * @param string|null $value The settings value.
	 *
	 * @return string
	 */
	public function sanitize_api( ?string $value ): string {
		// get the actual value.
		$actual_value = (string) get_option( 'easy_language_api', 'summ_ai' );

		// get the requested API.
		$api_obj = Apis::get_instance()->get_api_by_name( (string) $value );

		// return the actual value if the requested API is unknown.
		if ( ! $api_obj instanceof Api_Base ) {
			return $actual_value;
		}

		// do not allow to activate an API which could not be used (e.g. the API via WordPress connectors without a connector).
		if ( $actual_value !== $value && method_exists( $api_obj, 'is_available' ) && ! $api_obj->is_available() ) {
			if ( function_exists( 'add_settings_error' ) ) {
				/* translators: %1$s will be replaced by the API title. */
				add_settings_error( 'easy_language_api', 'easy_language_api_not_available', sprintf( __( 'The API %1$s could not be activated as it is not available.', 'easy-language' ), esc_html( $api_obj->get_title() ) ) );
			}
			return $actual_value;
		}

		// return the value.
		return (string) $value;
	}

	/**
	 * Return the configured settings object.
	 *
	 * @return \easySettingsForWordPress\Settings
	 */
	public function get_settings_object(): \easySettingsForWordPress\Settings {
		/**
		 * Get the object one time.
		 */
		if ( null === $this->settings_obj ) {
			$this->settings_obj = new \easySettingsForWordPress\Settings( EASY_LANGUAGE );
		}

		// return it.
		return $this->settings_obj;
	}

	/**
	 * Return the menu slug for the settings.
	 *
	 * @return string
	 */
	public function get_menu_slug(): string {
		return 'easy_language_settings';
	}

	/**
	 * Return the PHP page the settings will be using.
	 *
	 * @return string
	 */
	private function get_php_page(): string {
		return 'options-general.php';
	}
}
