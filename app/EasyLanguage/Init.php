<?php
/**
 * File for initializing the easy-language-own simplifications.
 *
 * @package easy-language
 */

namespace easyLanguage\EasyLanguage;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyLanguage\Plugin\Api_Base;
use easyLanguage\Plugin\Apis;
use easyLanguage\Plugin\Base;
use easyLanguage\Plugin\Helper;
use easyLanguage\Plugin\Intervals;
use easyLanguage\Plugin\Languages;
use easyLanguage\Plugin\Lock;
use easyLanguage\Plugin\Log;
use easyLanguage\Plugin\Settings;
use easyLanguage\Plugin\Setup;
use easyLanguage\Plugin\ThirdPartySupport_Base;
use easyLanguage\Dependencies\easyTransientsForWordPress\Transients;
use easySettingsForWordPress\Fields\Checkbox;
use easySettingsForWordPress\Fields\Checkboxes;
use easySettingsForWordPress\Fields\Number;
use easySettingsForWordPress\Fields\Radio;
use easySettingsForWordPress\Fields\Select;
use easySettingsForWordPress\Page;
use easySettingsForWordPress\Section;
use easySettingsForWordPress\Tab;
use WP_Admin_Bar;
use WP_Post;
use WP_Post_Type;
use WP_Query;
use WP_Role;
use WP_Screen;
use WP_Taxonomy;
use WP_Term;
use WP_User;

/**
 * Initializer for this plugin.
 */
class Init extends Base implements ThirdPartySupport_Base {

	/**
	 * Name of the option used as lock during the automatic simplification.
	 */
	public const AUTOMATIC_SIMPLIFICATION_LOCK = 'easy_language_automatic_simplification_lock';

	/**
	 * Marker for a foreign plugin (plugins, which are supported by this plugin but not maintained).
	 *
	 * @var bool
	 */
	protected bool $foreign_plugin = false;

	/**
	 * Marker for API-support.
	 *
	 * @var bool
	 */
	protected bool $supports_apis = true;

	/**
	 * Name of this plugin.
	 *
	 * @var string
	 */
	protected string $name = 'easy-language';

	/**
	 * Title of this plugin.
	 *
	 * @var string
	 */
	protected string $title = 'Easy Language';

	/**
	 * Instance of this object.
	 *
	 * @var ?Init
	 */
	private static ?Init $instance = null;

	/**
	 * Constructor for Init-Handler.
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
	public static function get_instance(): Init {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize this object.
	 *
	 * @return void
	 */
	public function init(): void {
		// get our own rewrite-handler.
		Rewrite::get_instance()->init( $this );

		// get our own switcher-handler.
		Switcher::get_instance()->init( $this );

		// get our own texts-handler.
		Texts::get_instance()->init( $this );

		// get our own parsers-handler.
		Parsers::get_instance()->init();

		// get PageBuilder support.
		PageBuilders::get_instance()->init();

		// get our own REST API-support-handler.
		Rest_Api::get_instance()->init();

		// get our own abilities-handler (WordPress Abilities API since 6.9).
		Abilities::get_instance()->init();

		// add settings.
		add_action( 'init', array( $this, 'add_settings' ), 30 );

		// backend simplification-hooks to show or hide simplified pages.
		add_action( 'admin_init', array( $this, 'admin_init_post_types' ) );
		add_action( 'admin_init', array( $this, 'admin_init_taxonomies' ) );
		add_action( 'pre_get_posts', array( $this, 'hide_simplified_posts' ) );
		add_filter( 'get_pages', array( $this, 'remove_simplified_pages' ) );

		// add ajax-actions hooks.
		add_action( 'wp_ajax_easy_language_add_simplification_object', array( $this, 'add_simplification_by_ajax' ) );
		add_action( 'wp_ajax_easy_language_run_simplification', array( $this, 'run_simplification_via_ajax' ) );
		add_action( 'wp_ajax_easy_language_run_data_deletion', array( $this, 'deletion_simplified_data' ) );
		add_action( 'wp_ajax_easy_language_get_info_delete_data', array( $this, 'get_info_about_deletion_of_simplified_data' ) );
		add_action( 'wp_ajax_easy_language_reset_processing_simplification', array( $this, 'ajax_reset_processing_simplification' ) );
		add_action( 'wp_ajax_easy_language_ignore_processing_simplification', array( $this, 'ajax_ignore_processing_simplification' ) );
		add_action( 'wp_ajax_easy_language_set_simplification_prevention_on_object', array( $this, 'ajax_set_simplification_prevention' ) );
		add_action( 'wp_ajax_easy_language_get_debug_info', array( $this, 'get_debug_info_by_ajax_request' ) );

		// embed files.
		add_action( 'wp_enqueue_scripts', array( $this, 'wp_enqueue_scripts' ), PHP_INT_MAX );

		// schedule hook.
		add_action( 'easy_language_automatic_simplification', array( $this, 'run_automatic_simplification' ) );

		// misc hooks.
		add_filter( 'admin_body_class', array( $this, 'add_body_class' ) );
		add_action( 'wp_ajax_easy_language_dismiss_intro_step_2', array( $this, 'dismiss_intro_step_2' ) );
		add_action( 'current_screen', array( $this, 'screen_actions' ) );
		add_action( 'update_option_WPLANG', array( $this, 'option_locale_changed' ), 10, 2 );
		add_action( 'admin_bar_menu', array( $this, 'add_simplification_button_in_admin_bar' ), 500 );
		add_action( 'admin_bar_menu', array( $this, 'show_simplification_process' ), 400 );
		add_filter( 'site_status_tests', array( $this, 'add_site_status_test' ) );
		add_filter( 'easy_language_get_object', array( $this, 'get_post_object' ), 20, 3 );
		add_filter( 'easy_language_get_object', array( $this, 'get_term_object' ), 10, 3 );
		add_filter( 'easy_language_first_simplify_dialog', array( $this, 'change_first_simplify_dialog' ), 10, 3 );
		add_filter( 'easy_language_get_object_by_wp_object', array( $this, 'get_term_object_by_wp_object' ), 10, 3 );

		// admin action hooks.
		add_action( 'admin_action_easy_language_create_automatic_cron', array( $this, 'create_automatic_simplification_cron' ) );
		add_action( 'admin_action_easy_language_delete_simplification', array( $this, 'delete_simplification' ) );
		add_action( 'admin_action_easy_language_delete_text_for_simplification', array( $this, 'delete_text_for_simplification' ) );
		add_action( 'admin_action_easy_language_delete_all_to_simplified_texts', array( $this, 'delete_all_to_simplified_texts' ) );
	}

	/**
	 * Add language-columns for each supported post type.
	 *
	 * @return void
	 */
	public function admin_init_post_types(): void {
		// bail if setup has not been run.
		if ( ! Setup::get_instance()->is_completed() ) {
			return;
		}

		// get active API.
		$api_obj = Apis::get_instance()->get_active_api();

		// bail if no API is set.
		if ( ! $api_obj instanceof Api_Base ) {
			return;
		}

		// bail if the actual WordPress-language is not in the supported source language list.
		$source_languages = Languages::get_instance()->get_possible_source_languages();
		if ( empty( $source_languages[ Helper::get_wp_lang() ] ) ) {
			return;
		}

		// get supported post-types and loop through them.
		foreach ( $this->get_supported_post_types() as $post_type => $enabled ) {
			// get the post type as object to get additional settings of it.
			$post_type_obj = get_post_type_object( $post_type );

			// bail if post type does not exist.
			if ( is_null( $post_type_obj ) ) {
				continue;
			}

			// bail if the post-type is invisible in the backend.
			if ( false === $post_type_obj->show_in_menu ) {
				continue;
			}

			add_filter( 'manage_' . $post_type . '_posts_columns', array( $this, 'add_post_type_columns' ) );
			add_action( 'manage_' . $post_type . '_posts_custom_column', array( $this, 'add_post_type_column_content' ), 10, 2 );
			add_filter( 'views_edit-' . $post_type, array( $this, 'add_post_type_view' ) );
		}

		// add filter for changed posts.
		add_action( 'restrict_manage_posts', array( $this, 'add_posts_filter' ) );
		add_action( 'parse_query', array( $this, 'posts_filter' ) );

		// support for nested pages: show simplified pages as action-links.
		if ( Helper::is_plugin_active( 'wp-nested-pages/nestedpages.php' ) ) {
			add_filter( 'post_row_actions', array( $this, 'add_post_row_action' ), 10, 2 );
		}
	}

	/**
	 * Add language-columns for each supported taxonomy.
	 *
	 * @return void
	 */
	public function admin_init_taxonomies(): void {
		// check updated terms.
		foreach ( $this->get_supported_taxonomies() as $taxonomy => $enabled ) {
			add_action( 'saved_' . $taxonomy, array( $this, 'update_translation_of_term' ), 10, 4 );
			add_filter( 'manage_edit-' . $taxonomy . '_columns', array( $this, 'add_taxonomy_columns' ) );
			add_action( 'manage_' . $taxonomy . '_custom_column', array( $this, 'add_taxonomy_column_content' ), 10, 3 );
		}
	}

	/**
	 * Add one column for each enabled language in supported post-types.
	 *
	 * @param array<string,string> $columns The columns of this post-table.
	 *
	 * @return array<string,string>
	 */
	public function add_post_type_columns( array $columns ): array {
		// bail if we're looking at trash.
		$status = get_query_var( 'post_status' );

		// create a new array for columns to get clean ordering.
		$new_columns          = array();
		$new_columns['cb']    = $columns['cb'];
		$new_columns['title'] = $columns['title'];

		// add only one column in trash-view.
		if ( 'trash' === $status ) {
			// create new array for columns to get clean ordering.
			$new_columns['easy-language'] = __( 'Used simplification', 'easy-language' );
			return array_merge( $new_columns, $columns );
		}

		// get actual supported languages.
		foreach ( Languages::get_instance()->get_active_languages() as $language_code => $settings ) {
			$new_columns[ 'easy-language-' . strtolower( $language_code ) ] = $settings['label'];
		}

		// return result.
		return array_merge( $new_columns, $columns );
	}

	/**
	 * Add content for the new added columns in post-types.
	 *
	 * @param string $column The column.
	 * @param int    $post_id The post-id.
	 *
	 * @return void
	 */
	public function add_post_type_column_content( string $column, int $post_id ): void {
		// get active API for automatic simplification.
		$api_obj = Apis::get_instance()->get_active_api();

		// bail if no API could be loaded.
		if ( ! $api_obj instanceof Api_Base ) {
			return;
		}

		// get the object of this post.
		$post_object = new Post_Object( $post_id );

		// show only the used language in trash.
		if ( 'easy-language' === $column && 'trash' === get_post_status( $post_id ) ) {
			// get the post-language.
			$language_array = $post_object->get_language();
			$language       = reset( $language_array );
			if ( ! empty( $language ) ) {
				// show title of the used language.
				echo esc_html( $language['label'] );
			}
			return;
		}

		// get actual supported languages.
		foreach ( Languages::get_instance()->get_active_languages() as $language_code => $settings ) {
			// bail if this is not our column.
			if ( 'easy-language-' . strtolower( $language_code ) !== $column ) {
				continue;
			}

			// check if this object is already simplified in this language.
			if ( false !== $post_object->is_simplified_in_language( $language_code ) ) {
				// yes, it is simplified.

				// get the post-ID of the simplified object.
				$simplified_post_id = $post_object->get_simplification_in_language( $language_code );

				// get page-builder of this object.
				$simplified_post_obj = new Post_Object( $simplified_post_id );
				$page_builder        = $simplified_post_obj->get_page_builder();

				// get link to view object in frontend.
				$show_link = get_permalink( $simplified_post_obj->get_id() );
				if ( ! $show_link ) {
					$show_link = '';
				}

				// do not show anything if the used page builder plugin is not available.
				if ( $page_builder && false === $page_builder->is_active() ) {
					/* translators: %1$s will be replaced by the name of the PageBuilder (like Elementor) */
					echo '<span class="dashicons dashicons-warning easy-dialog-for-wordpress" data-dialog="' . esc_attr( Helper::get_dialog_for_unavailable_page_builder( $post_object, $page_builder ) ) . '" title="' . esc_attr( sprintf( __( 'Used page builder %1$s not available', 'easy-language' ), esc_html( $page_builder->get_name() ) ) ) . '"></span>';

					// get the link to delete this simplification.
					$delete_simplification = get_delete_post_link( $simplified_post_id );
					if ( ! is_string( $delete_simplification ) ) {
						$delete_simplification = '';
					}

					// show link to delete the simplified object.
					/* translators: %1$s is the name of the language */
					echo '<a href="' . esc_url( $delete_simplification ) . '" class="dashicons dashicons-trash easy-language-trash" title="' . esc_attr( sprintf( __( 'Delete simplification in %1$s.', 'easy-language' ), esc_html( $settings['label'] ) ) ) . '" data-object-type-name="' . esc_attr( $post_object->get_type_name() ) . '" data-title="' . esc_attr( $post_object->get_title() ) . '">&nbsp;</a>';
					continue;
				}

				// get page-builder-specific edit-link if the user has capability for it.
				if ( $page_builder && current_user_can( 'edit_el_simplifier' ) ) {
					$edit_simplification = $page_builder->get_edit_link();

					// show the link to add simplification for this language.
					/* translators: %1$s is the name of the language */
					echo '<a href="' . esc_url( $edit_simplification ) . '" class="dashicons dashicons-edit" title="' . esc_attr( sprintf( __( 'Edit simplification in %1$s.', 'easy-language' ), esc_html( $settings['label'] ) ) ) . '">&nbsp;</a>';
				}

				// create link to run simplification of this object via API (if available).
				if ( current_user_can( 'edit_el_simplifier' ) ) {
					// get quota-state of this object.
					$quota_status = $simplified_post_obj->get_quota_state( $api_obj );

					// only if it is ok and API is configured show simplify-icon.
					if ( 'ok' === $quota_status['status'] && $api_obj->is_configured() ) {
						// get link to add simplification.
						$do_simplification = $simplified_post_obj->get_simplification_via_api_link();

						// get link to delete this simplification.
						$post_permalinks = get_permalink( $simplified_post_id );
						if ( ! is_string( $post_permalinks ) ) {
							$post_permalinks = '';
						}

						// show link to simplify this object via api.
						/* translators: %1$s is the name of the language, %2$s is the name of the used API, %3$s will be the API-title */
						echo '<a href="' . esc_url( $do_simplification ) . '" class="dashicons dashicons-translation easy-language-translate-object" data-id="' . absint( $simplified_post_obj->get_id() ) . '" data-link="' . esc_url( $post_permalinks ) . '" data-object-type="' . esc_attr( $simplified_post_obj->get_type() ) . '" title="' . esc_attr( sprintf( __( 'Simplify this %1$s in %2$s with %3$s.', 'easy-language' ), esc_html( $post_object->get_type_name() ), esc_html( $settings['label'] ), esc_html( $api_obj->get_title() ) ) ) . '">&nbsp;</a>';
					} elseif ( 'above_entry_limit' === $quota_status['status'] && $api_obj->is_configured() ) {
						// show simple not clickable icon if API is configured but limit for texts is exceeded.
						/* translators: %1$s will be replaced by the object name (like "page"), %2$s will be replaced by the API name (like SUMM AI), %3$s will be replaced by the API-title */
						echo '<span class="dashicons dashicons-translation" title="' . esc_attr( sprintf( __( 'To many text-widgets in this %1$s for simplification with %2$s. The %3$s will be simplified in background automatically.', 'easy-language' ), esc_html( $post_object->get_type_name() ), esc_html( $api_obj->get_title() ), esc_html( $post_object->get_type_name() ) ) ) . '">&nbsp;</span>';
					} elseif ( $api_obj->is_configured() ) {
						// show simple not clickable icon if API is configured but no quota available.
						/* translators: %1$s will be replaced by the object name (like "page"), %2$s will be replaced by the API name (like SUMM AI), %3$s will be replaced by the API-title */
						echo '<span class="dashicons dashicons-translation" title="' . esc_attr( sprintf( __( 'Not enough quota to simplify this %1$s in %2$s with %3$s.', 'easy-language' ), esc_html( $post_object->get_type_name() ), esc_html( $settings['label'] ), esc_html( $api_obj->get_title() ) ) ) . '">&nbsp;</span>';
					} elseif ( $api_obj->has_settings() ) {
						// show simple not clickable icon if API is not configured.
						/* translators: %1$s will be replaced by the API-title */
						echo '<span class="dashicons dashicons-translation" title="' . esc_attr( sprintf( __( 'API %1$s not configured.', 'easy-language' ), $api_obj->get_title() ) ) . '">&nbsp;</span>';
					}

					// show quota hint.
					$this->show_quota_hint( $api_obj );
				}

				// show link to view the object in frontend.
				echo '<a href="' . esc_url( $show_link ) . '" class="dashicons dashicons-admin-site-alt3" target="_blank" title="' . esc_attr( __( 'Show in fronted (open new window)', 'easy-language' ) ) . '">&nbsp;</a>';

				// get link to delete this simplification if user has capability for it.
				if ( current_user_can( 'delete_el_simplifier' ) ) {
					$delete_simplification = get_delete_post_link( $simplified_post_id );
					if ( ! $delete_simplification ) {
						$delete_simplification = '';
					}

					// show link to delete the simplified post.
					/* translators: %1$s is the name of the language */
					echo '<a href="' . esc_url( $delete_simplification ) . '" class="dashicons dashicons-trash easy-language-trash" title="' . esc_attr( sprintf( __( 'Delete simplification in %1$s.', 'easy-language' ), $settings['label'] ) ) . '" data-object-type-name="' . esc_attr( $post_object->get_type_name() ) . '" data-title="' . esc_attr( $post_object->get_title() ) . '">&nbsp;</a>';
				}

				// show mark if automatic simplification for this object is prevented.
				if ( $simplified_post_obj->is_automatic_mode_prevented() && 1 === absint( get_option( 'easy_language_automatic_simplification_enabled', 1 ) ) ) {
					$dialog = array(
						/* translators: %1$s will be replaced by the object-title */
						'title'   => sprintf( __( 'Enable automatic simplification?', 'easy-language' ), esc_html( $post_object->get_title() ) ),
						'texts'   => array(
							/* translators: %1$s will be replaced by the API-title */
							'<p>' . sprintf( __( 'After activation the texts in this object will automatic simplified with the API %1$s.', 'easy-language' ), esc_html( $api_obj->get_title() ) ) . '</p>',
						),
						'buttons' => array(
							array(
								'action'  => 'easy_language_prevent_automatic_simplification( ' . absint( $simplified_post_obj->get_id() ) . ', "' . $simplified_post_obj->get_type() . '", false, null , "location.reload();" );',
								'variant' => 'primary',
								'text'    => __( 'Yes, enable it', 'easy-language' ),
							),
							array(
								'action'  => 'closeDialog();',
								'variant' => 'secondary',
								'text'    => __( 'No, let it disabled', 'easy-language' ),
							),
						),
					);
					echo '<span class="dashicons dashicons-admin-generic easy-language-automatic-simplification-prevented easy-dialog-for-wordpress" data-dialog="' . esc_attr( Helper::get_json( $dialog ) ) . '" title="' . esc_attr__( 'Automatic simplification is prevented', 'easy-language' ) . '"></span>';
				}

				// show mark if the original object has been changed.
				if ( $post_object->has_changed( $language_code ) && current_user_can( 'edit_el_simplifier' ) ) {
					echo '<span class="dashicons dashicons-image-rotate" title="' . esc_attr__( 'Original content has been changed!', 'easy-language' ) . '"></span>';
				}

				// show a link to debug this object for admin only.
				if ( current_user_can( 'manage_options' ) && 1 === absint( get_option( 'easy_language_show_debug_info' ) ) ) {
					$debug_config = array(
						'id'   => $simplified_post_obj->get_id(),
						'type' => $simplified_post_obj->get_type(),
					);
					echo '<a href="#" class="dashicons dashicons-admin-tools easy-language-debug-object" data-debug-config="' . esc_attr( Helper::get_json( $debug_config ) ) . '" title="' . esc_attr( __( 'Debug the content', 'easy-language' ) ) . '">&nbsp;</a>';
				}
			} else {
				// create the link to simplify this post if the used pagebuilder is active.
				$page_builder = $post_object->get_page_builder();

				// bail if the parser object could not be loaded.
				if ( ! $page_builder instanceof Parser_Base ) {
					return;
				}

				// if detected page builder is active.
				if ( $page_builder->is_active() ) {
					// get simplification-URL.
					$create_simplification_link = $post_object->get_simplification_link( $language_code );

					// add warning before adding the simplified object if used pagebuilder is unknown.
					$add_class                 = 'easy-dialog-for-wordpress';
					$show_page_builder_warning = false;
					if ( 'Undetected' === $page_builder->get_name() ) {
						$show_page_builder_warning = true;
						$add_class                 = 'easy-language-missing-pagebuilder-warning';
					}

					// define dialog for click on simplify-link.
					$dialog = array(
						/* translators: %1$s will be replaced by the object-title */
						'title'   => sprintf( __( 'Add simplification for %1$s', 'easy-language' ), esc_html( $post_object->get_title() ) ),
						'texts'   => array(
							/* translators: %1$s will be replaced by the object-type-name (e.g. post or page), %2$s will be replaced by the API-title */
							'<p>' . sprintf( __( 'Please decide how you want to proceed to simplify this %1$s.<br>Note that the use of the API %2$s may incur costs.', 'easy-language' ), esc_html( $post_object->get_type_name() ), esc_html( $api_obj->get_title() ) ) . '</p>',
						),
						'buttons' => array(
							array(
								'action'  => 'easy_language_add_simplification_object(' . absint( $post_id ) . ', "' . $post_object->get_type() . '", "' . esc_attr( $language_code ) . '", "auto", true );',
								'variant' => 'primary',
								/* translators: %1$s will be replaced by the API title */
								'text'    => sprintf( __( 'Simplify now via %1$s', 'easy-language' ), esc_html( $api_obj->get_title() ) ),
							),
							array(
								'action'  => 'easy_language_add_simplification_object(' . absint( $post_id ) . ', "' . $post_object->get_type() . '", "' . esc_attr( $language_code ) . '", "manually", ' . $api_obj->is_configured() . ' );',
								'variant' => 'secondary',
								/* translators: %1$s will be replaced by the object-type-name (e.g. post or page) */
								'text'    => sprintf( __( 'Just add %1$s', 'easy-language' ), esc_html( $post_object->get_type_name() ) ),
							),
							array(
								'action' => 'closeDialog();',
								'text'   => __( 'Cancel', 'easy-language' ),
							),
						),
					);

					// add settings-button.
					if ( current_user_can( 'manage_options' ) ) {
						$dialog['buttons'][] = array(
							'href'      => esc_url( Helper::get_settings_page_url() ),
							'className' => 'dashicons dashicons-admin-generic',
							'text'      => '&nbsp;',
						);
					}

					/**
					 * Filter the dialog.
					 *
					 * @since 2.0.0 Available since 2.0.0.
					 *
					 * @param array<string,mixed> $dialog The dialog configuration.
					 * @param Api_Base $api_obj The used API as an object.
					 * @param Post_Object $post_object The Post as an object.
					 */
					$dialog = apply_filters( 'easy_language_first_simplify_dialog', $dialog, $api_obj, $post_object );

					// show link to add simplification for this language.
					/* translators: %1$s is the name of the language */
					echo '<a href="' . esc_url( $create_simplification_link ) . '" class="dashicons dashicons-plus ' . esc_attr( $add_class ) . '" data-dialog="' . esc_attr( Helper::get_json( $dialog ) ) . '" data-title="' . esc_attr( $post_object->get_title() ) . '" data-object-type-name="' . esc_attr( $post_object->get_type_name() ) . '" title="' . esc_attr( sprintf( __( 'Simplify this %1$s in %2$s with %3$s.', 'easy-language' ), esc_html( $post_object->get_type_name() ), esc_html( $settings['label'] ), esc_html( $api_obj->get_title() ) ) ) . '">&nbsp;</a>';

					// if the detected pagebuilder is "undetected" show warning.
					if ( false !== $show_page_builder_warning ) {
						/* translators: %1$s is the name of the object (e.g. page or post) */
						echo '<span class="dashicons dashicons-warning easy-dialog-for-wordpress" data-dialog="' . esc_attr( Helper::get_dialog_for_unavailable_page_builder( $post_object, $page_builder ) ) . '" title="' . esc_attr( sprintf( __( 'This %1$s has been edited with an unknown page builder or the classic editor', 'easy-language' ), esc_html( $post_object->get_type_name() ) ) ) . '"></span>';
					}
				} else {
					// otherwise should warning that the for this object used page builder is not active or not supported.
					/* translators: %1$s will be replaced by the name of the PageBuilder (like Elementor) */
					echo '<span class="dashicons dashicons-warning easy-dialog-for-wordpress" data-dialog="' . esc_attr( Helper::get_dialog_for_unavailable_page_builder( $post_object, $page_builder ) ) . '" title="' . esc_attr( sprintf( __( 'Used page builder %1$s not available', 'easy-language' ), esc_html( $page_builder->get_name() ) ) ) . '"></span>';
				}
			}
		}
	}

	/**
	 * Hide our simplified objects in queries for actively supported post types in backend.
	 *
	 * @param WP_Query $query The query-object.
	 *
	 * @return void
	 */
	public function hide_simplified_posts( WP_Query $query ): void {
		// bail if we are not in wp-admin.
		if ( ! is_admin() ) {
			return;
		}

		// bail if filter used disabled.
		if ( '' !== $query->get( 'do_not_use_easy_language_filter' ) ) {
			return;
		}

		// bail if we are in trash.
		if ( $query->get( 'post_status' ) === 'trash' ) {
			return;
		}

		// get the active API.
		$api = Apis::get_instance()->get_active_api();

		// bail if no API is enabled.
		if ( ! $api instanceof Api_Base ) {
			return;
		}

		// get our supported post-types.
		$post_types = $this->get_supported_post_types();

		// get the requested post-types if they are a post-type.
		$hide_simplified_posts = false;
		if ( is_array( $query->get( 'post_type' ) ) ) {
			foreach ( $query->get( 'post_type' ) as $post_type ) {
				if ( ! empty( $post_types[ $post_type ] ) ) {
					$hide_simplified_posts = true;
				}
			}
		} elseif ( ! empty( $post_types[ $query->get( 'post_type' ) ] ) ) {
			$hide_simplified_posts = true;
		}
		if ( $hide_simplified_posts ) {
			// get the existing meta query (e.g. from our own posts_filter()) to merge it with ours.
			$existing_meta_query = $query->get( 'meta_query' );

			// define our meta query.
			$meta_query = array(
				array(
					'key'     => 'easy_language_simplification_original_id',
					'compare' => 'NOT EXISTS',
				),
			);

			// get language from request.
			$language = filter_input( INPUT_GET, 'lang', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

			// check if the requested language is supported by our plugin (same list as used for the views).
			$languages = Languages::get_instance()->get_active_languages();

			// change the request for post to show only them who are simplified in the given language.
			if ( ! is_null( $language ) && ! empty( $languages[ $language ] ) ) {
				$meta_query = array(
					'relation' => 'AND',
					array(
						'key'     => 'easy_language_simplified_in',
						'value'   => $language,
						'compare' => 'LIKE',
					),
					array(
						'key'     => 'easy_language_simplification_original_id',
						'compare' => 'NOT EXISTS',
					),
				);
			}

			// merge it with the existing meta query.
			if ( is_array( $existing_meta_query ) && ! empty( $existing_meta_query ) ) {
				$meta_query = array(
					'relation' => 'AND',
					$existing_meta_query,
					$meta_query,
				);
			}

			// set the resulting meta query.
			$query->set( 'meta_query', $meta_query );
		}
	}

	/**
	 * If locale setting changed in WP, change the plugin-settings.
	 *
	 * @param string      $old_value The old value of the changed option.
	 * @param null|string $new_value The new value of the changed option.
	 *
	 * @return void
	 */
	public function option_locale_changed( string $old_value, null|string $new_value ): void {
		// if new value is empty, use our fallback.
		if ( empty( $new_value ) ) {
			$new_value = EASY_LANGUAGE_LANGUAGE_FALLBACK;
		}

		// same for old_value.
		if ( empty( $old_value ) ) {
			$old_value = EASY_LANGUAGE_LANGUAGE_FALLBACK;
		}

		// get actual setting for source languages.
		$languages = get_option( 'easy_language_source_languages', array() );

		// remove the old-value from list, if it exists there.
		if ( isset( $languages[ $old_value ] ) ) {
			unset( $languages[ $old_value ] );
		}

		// check if the new value is supported as source language by active APIs.
		$add     = false;
		$api_obj = Apis::get_instance()->get_active_api();
		if ( $api_obj instanceof Api_Base ) {
			$source_languages = $api_obj->get_supported_source_languages();
			if ( ! empty( $source_languages[ $new_value ] ) ) {
				$add = true;
			}
		}

		// add the new language as activate language.
		if ( false !== $add ) {
			$languages[ $new_value ] = '1';
		}

		// update resulting setting.
		update_option( 'easy_language_source_languages', $languages );

		// update SUMM AI setting.
		$languages = array( $new_value => '1' );
		update_option( 'easy_language_summ_ai_source_languages', $languages );

		// Log event.
		/* translators: %1$s will be replaced by the old value, %2$s by the new one. */
		Log::get_instance()->add_log( sprintf( __( 'Locale in WordPress changed from %1$s to %2$s', 'easy-language' ), $old_value, $new_value ), 'success' );
	}

	/**
	 * Add simplification-button in admin bar in frontend.
	 *
	 * @param WP_Admin_Bar $admin_bar The admin-bar-object.
	 *
	 * @return void
	 */
	public function add_simplification_button_in_admin_bar( WP_Admin_Bar $admin_bar ): void {
		// do not show anything in wp-admin.
		if ( is_admin() ) {
			return;
		}

		// do not show if the user has no capabilities for this.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// get active API.
		$api_obj = Apis::get_instance()->get_active_api();

		// bail if no API is set.
		if ( ! ( $api_obj instanceof Api_Base ) ) {
			return;
		}

		// bail if actual WordPress-language is not in the supported source language list.
		$source_languages = $api_obj->get_supported_source_languages();
		if ( empty( $source_languages[ Helper::get_wp_lang() ] ) ) {
			return;
		}

		// get the active languages.
		$target_languages = Languages::get_instance()->get_active_languages();

		// if actual language is not supported as source language, do not show anything.
		if ( empty( $target_languages ) ) {
			return;
		}

		// get current object id.
		$object_id = get_queried_object_id();

		// get our own object for the requested object.
		$object = $this->get_object_by_wp_object( get_queried_object(), $object_id );
		if ( false === $object ) {
			return;
		}

		// bail if used pagebuilder prevent display of translate-option in frontend (e.g. to use its own options).
		if ( $object->get_page_builder() && false !== $object->get_page_builder()->hide_translate_menu_in_frontend() ) {
			return;
		}

		// check if this object is a simplified object.
		if ( $object->is_simplified() ) {
			$object_id = $object->get_original_object_as_int();
			// get new object as base for the listing.
			$object = $this->get_object_by_wp_object( get_queried_object(), $object_id );
		}

		// bail if not object could be loaded.
		if ( ! $object instanceof Objects ) {
			return;
		}

		// bail if post type is not supported.
		if ( ! $this->is_post_type_supported( $object->get_type() ) ) {
			return;
		}

		// secure the menu ID.
		$id = 'easy-language-translate-button';

		// get object type name.
		$object_type_name = $object->get_type_name();

		// add not clickable main menu where all languages will be added as dropdown-items.
		$admin_bar->add_menu(
			array(
				'id'     => $id,
				'parent' => null,
				'group'  => null,
				/* translators: %1$s will be replaced by the object-name (e.g. page oder post) */
				'title'  => sprintf( __( 'Simplify this %1$s', 'easy-language' ), esc_html( $object_type_name ) ),
				'href'   => '',
			)
		);

		// add sub-entry for each possible target language.
		Helper::generate_admin_bar_language_menu( $id, $admin_bar, $target_languages, $object, $object_type_name );
	}

	/**
	 * Initialize our main CLI-functions.
	 *
	 * @return void
	 * @noinspection PhpFullyQualifiedNameUsageInspection
	 */
	public function cli(): void {
		\WP_CLI::add_command( 'easy-language', 'easyLanguage\EasyLanguage\Cli' );
	}

	/**
	 * Return supported post-types.
	 *
	 * @return array<string>
	 */
	public function get_supported_post_types(): array {
		// get the setting.
		$supported_post_types = get_option( 'easy_language_post_types' );

		// if the setting is empty, return an empty array.
		if ( ! is_array( $supported_post_types ) ) {
			return array();
		}

		// return the list of supported post types.
		return $supported_post_types;
	}

	/**
	 * Return whether the given post-type is supported.
	 *
	 * @param string $post_type The name of the requested post-type.
	 *
	 * @return bool
	 */
	public function is_post_type_supported( string $post_type ): bool {
		$post_types = $this->get_supported_post_types();
		return ! empty( $post_types[ $post_type ] );
	}

	/**
	 * Return supported taxonomies.
	 *
	 * @return array<string>
	 */
	public function get_supported_taxonomies(): array {
		// get the setting.
		$supported_taxonomies = get_option( 'easy_language_taxonomies' );

		// if setting is empty, return an empty array.
		if ( ! is_array( $supported_taxonomies ) ) {
			return array();
		}

		// return the list of supported post types.
		return $supported_taxonomies;
	}

	/**
	 * Return whether the given taxonomy is supported.
	 *
	 * @param string $taxonomy The name of the requested taxonomy.
	 *
	 * @return bool
	 */
	public function is_taxonomy_supported( string $taxonomy ): bool {
		return ! empty( $taxonomy ) && array_key_exists( $taxonomy, $this->get_supported_taxonomies() );
	}

	/**
	 * Return whether the actual user is allowed to edit the given object.
	 *
	 * Checks the object-specific capability (edit_post or edit_term) and if the post-type or taxonomy is supported.
	 *
	 * @param int    $object_id The ID of the object.
	 * @param string $object_type The type of the object (post-type or taxonomy).
	 *
	 * @return bool
	 */
	public function current_user_can_edit_object( int $object_id, string $object_type ): bool {
		// bail if no ID is given.
		if ( 0 === $object_id ) {
			return false;
		}

		// check terms.
		if ( ! empty( $object_type ) && taxonomy_exists( $object_type ) ) {
			// bail if taxonomy is not supported.
			if ( ! $this->is_taxonomy_supported( $object_type ) ) {
				return false;
			}

			// bail if term does not exist in this taxonomy.
			if ( ! get_term( $object_id, $object_type ) instanceof WP_Term ) {
				return false;
			}

			// return whether the user could edit this term.
			return current_user_can( 'edit_term', $object_id );
		}

		// get the post.
		$post = get_post( $object_id );

		// bail if post does not exist.
		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		// bail if the given type does not match the post-type.
		if ( ! empty( $object_type ) && $object_type !== $post->post_type ) {
			return false;
		}

		// bail if post-type is not supported.
		if ( ! $this->is_post_type_supported( $post->post_type ) ) {
			return false;
		}

		// return whether the user could edit this post.
		return current_user_can( 'edit_post', $object_id );
	}

	/**
	 * Run on plugin-activation.
	 *
	 * @return void
	 */
	public function install(): void {
		// set supported language to one matching the project-language.
		if ( ! get_option( 'easy_language_languages' ) ) {
			$languages = array();
			$api_obj   = Apis::get_instance()->get_api_by_name( 'no_api' );
			if ( false === $api_obj ) {
				$api_obj = Apis::get_instance()->get_available_apis()[0];
			}
			$mappings = $api_obj->get_mapping_languages();
			foreach ( $api_obj->get_supported_source_languages() as $source_language => $enabled ) {
				if ( ! empty( $mappings[ $source_language ] ) ) {
					foreach ( $mappings[ $source_language ] as $language ) {
						$languages[ $language ] = '1';
					}
				}
			}
			update_option( 'easy_language_languages', $languages );
		}

		// get our own simplifier-role.
		$translator_role = get_role( 'el_simplifier' );

		// get all simplified, draft and marked objects in any supported language to set them to publish.
		foreach ( $this->get_supported_post_types() as $post_type => $enabled ) {
			$query = array(
				'post_type'                       => $post_type,
				'posts_per_page'                  => -1,
				'post_status'                     => array( 'any', 'trash' ),
				'fields'                          => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the simplified objects are linked to their originals via post meta, there is no other way to query them
				'meta_query'                      => array(
					'relation' => 'AND',
					array(
						'key'     => 'easy_language_simplification_original_id',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => 'easy_language_simplification_state_changed_from',
						'compare' => 'EXISTS',
					),
				),
				'do_not_use_easy_language_filter' => true,
			);
			$results = new WP_Query( $query );
			foreach ( $results->get_posts() as $post_id ) {
				// get its int value.
				$post_id = absint( $post_id );

				// bail if no ID is given.
				if ( 0 === $post_id ) {
					continue;
				}

				// get state this post hav before.
				$post_state = get_post_meta( $post_id, 'easy_language_simplification_state_changed_from', true );

				// set the state.
				$array = array(
					'ID'          => $post_id,
					'post_status' => $post_state,
				);
				wp_update_post( $array );

				// remove marker.
				delete_post_meta( $post_id, 'easy_language_simplification_state_changed_from' );
			}

			// get post-type-names.
			$post_type_names = \easyLanguage\Plugin\Init::get_instance()->get_post_type_names();

			// add cap for translator-role to edit this post-types.
			if ( ! empty( $post_type_names[ $post_type ] ) && $translator_role instanceof WP_Role ) {
				$translator_role->add_cap( 'create_' . $post_type_names[ $post_type ] );
				$translator_role->add_cap( 'delete_' . $post_type_names[ $post_type ] );
				$translator_role->add_cap( 'delete_others_' . $post_type_names[ $post_type ] );
				$translator_role->add_cap( 'delete_published_' . $post_type_names[ $post_type ] );
				$translator_role->add_cap( 'delete_private_' . $post_type_names[ $post_type ] );
				$translator_role->add_cap( 'edit_' . $post_type_names[ $post_type ] );
				$translator_role->add_cap( 'edit_others_' . $post_type_names[ $post_type ] );
				$translator_role->add_cap( 'edit_published_' . $post_type_names[ $post_type ] );
				$translator_role->add_cap( 'publish_' . $post_type_names[ $post_type ] );
			}
		}

		// enable automatic simplifications.
		if ( ! get_option( 'easy_language_automatic_simplification_enabled' ) ) {
			update_option( 'easy_language_automatic_simplification_enabled', 1 );
		}

		// set amount of simplification items per automatic run.
		if ( ! get_option( 'easy_language_automatic_item_count' ) ) {
			update_option( 'easy_language_automatic_item_count', 6 );
		}

		// set intervall for automatic simplifications.
		if ( ! get_option( 'easy_language_automatic_simplification' ) ) {
			update_option( 'easy_language_automatic_simplification', 'easy_language_15minutly' );
		}

		// check if automatic interval exist, if not create it.
		if ( ! wp_next_scheduled( 'easy_language_automatic_simplification' ) ) {
			// add it.
			wp_schedule_event( time(), get_option( 'easy_language_automatic_simplification', 'easy_language_15minutly' ), 'easy_language_automatic_simplification' );
		}

		// set db cache for icons.
		if ( ! get_option( 'easy_language_icons' ) ) {
			update_option( 'easy_language_icons', array() );
		}

		// Log event.
		Log::get_instance()->add_log( __( 'Plugin activated', 'easy-language' ), 'success' );

		// validate language support on API.
		$api_obj = Apis::get_instance()->get_active_api();
		if ( $api_obj instanceof Api_Base ) {
			Helper::validate_language_support_on_api( $api_obj );
		}

		// add the settings.
		$this->add_settings();
	}

	/**
	 * Run on deactivation.
	 *
	 * @return void
	 */
	public function deactivation(): void {
		// remove scheduled simplifications requested via abilities.
		wp_unschedule_hook( Abilities::CRON_HOOK );

		// remove the markers of the requesting users of these scheduled simplifications.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- gets the object-specific markers of this plugin (option name prefix + object ID), no WP API available to get options by prefix
		$option_names = $wpdb->get_col( $wpdb->prepare( 'SELECT `option_name` FROM %i WHERE `option_name` LIKE %s', $wpdb->options, $wpdb->esc_like( 'easy_language_ability_user_' ) . '%' ) );
		foreach ( $option_names as $option_name ) {
			delete_option( $option_name );
		}

		// remove the automatic simplification (it will be scheduled again on activation).
		wp_clear_scheduled_hook( 'easy_language_automatic_simplification' );

		// get new state setting.
		$new_state_setting = get_option( 'easy_language_state_on_deactivation', 'draft' );

		// if it is not disabled, go further.
		if ( 'disabled' !== $new_state_setting ) {
			// get all simplified objects in any supported language to set them to draft.
			foreach ( $this->get_supported_post_types() as $post_type => $enabled ) {
				$query = array(
					'post_type'                       => $post_type,
					'posts_per_page'                  => -1,
					'post_status'                     => array( 'any', 'trash' ),
					'fields'                          => 'ids',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the simplified objects are linked to their originals via post meta, there is no other way to query them
					'meta_query'                      => array(
						array(
							'key'     => 'easy_language_simplification_original_id',
							'compare' => 'EXISTS',
						),
					),
					'do_not_use_easy_language_filter' => true,
				);
				$results = new WP_Query( $query );
				foreach ( $results->get_posts() as $post_id ) {
					// get its int value.
					$post_id = absint( $post_id );

					// get actual state.
					$post_state = get_post_status( $post_id );

					// update post-state.
					$array = array(
						'ID'          => $post_id,
						'post_status' => $new_state_setting,
					);
					wp_update_post( $array );

					// save which state the post had before.
					update_post_meta( $post_id, 'easy_language_simplification_state_changed_from', $post_state );
				}
			}
		}

		// Log event.
		Log::get_instance()->add_log( __( 'Plugin deactivated', 'easy-language' ), 'success' );
	}

	/**
	 * Run during uninstallation of this plugin.
	 *
	 * @return void
	 */
	public function uninstall(): void {
		// remove all by any API simplified objects.
		foreach ( Apis::get_instance()->get_available_apis() as $api_object ) {
			foreach ( $api_object->get_simplified_post_type_objects() as $post_id ) {
				wp_delete_post( $post_id, true );
			}
		}

		// get the database-object.
		global $wpdb;

		// remove all other simplified posts (e.g. of post types which are not supported anymore or not registered).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the simplified objects are linked to their originals via post meta, the post types of them might not be registered anymore
		$post_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT `post_id` FROM %i WHERE `meta_key` = %s', $wpdb->postmeta, 'easy_language_simplification_original_id' ) );
		foreach ( $post_ids as $post_id ) {
			wp_delete_post( absint( $post_id ), true );
		}

		// remove all simplified terms (also of taxonomies which are not supported anymore or not registered).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the simplified terms are linked to their originals via term meta, the taxonomies of them might not be registered anymore
		$terms = $wpdb->get_results( $wpdb->prepare( 'SELECT DISTINCT tt.`term_id`, tt.`taxonomy` FROM %i tm INNER JOIN %i tt ON tt.`term_id` = tm.`term_id` WHERE tm.`meta_key` = %s', $wpdb->termmeta, $wpdb->term_taxonomy, 'easy_language_simplification_original_id' ), ARRAY_A );
		foreach ( $terms as $term ) {
			// register a not registered taxonomy temporarily, as WordPress could not delete terms of it otherwise.
			$temporary_taxonomy = ! taxonomy_exists( $term['taxonomy'] );
			if ( $temporary_taxonomy ) {
				register_taxonomy( $term['taxonomy'], array(), array( 'public' => false ) );
			}

			// delete the term.
			wp_delete_term( absint( $term['term_id'] ), $term['taxonomy'] );

			// remove the temporary taxonomy.
			if ( $temporary_taxonomy ) {
				unregister_taxonomy( $term['taxonomy'] );
			}
		}

		// delete the term meta of this plugin.
		$term_meta_keys = array( 'easy_language_simplified_in', 'easy_language_text_language', 'easy_language_simplification_original_id', 'easy_language_source_language', 'easy_language_simplification_language', 'easy_language_api' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- get the language-specific change-markers of this plugin, no WP API available to get meta keys by pattern
		$changed_keys = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT `meta_key` FROM %i WHERE `meta_key` LIKE %s', $wpdb->termmeta, $wpdb->esc_like( 'easy_language_' ) . '%' . $wpdb->esc_like( '_changed' ) ) );
		foreach ( array_merge( $term_meta_keys, $changed_keys ) as $meta_key ) {
			delete_metadata( 'term', 0, $meta_key, '', true );
		}

		// delete meta keys on parent objects.
		delete_post_meta_by_key( 'easy_language_simplified_in' );
		delete_post_meta_by_key( 'easy_language_text_language' );

		// remove simplified texts.
		foreach ( Db::get_instance()->get_entries() as $entry ) {
			$entry->delete();
		}

		// remove all 'easy_language_text_language'-marker.
		$query   = array(
			'post_status'    => 'any',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the simplified objects are linked to their originals via post meta, there is no other way to query them
			'meta_query'     => array(
				array(
					'key'     => 'easy_language_text_language',
					'compare' => 'EXISTS',
				),
			),
			'fields'         => 'ids',
			'posts_per_page' => -1,
		);
		$results = new WP_Query( $query );
		foreach ( $results->get_posts() as $post_id ) {
			// get its int value.
			$post_id = absint( $post_id );

			// bail if no ID is given.
			if ( 0 === $post_id ) {
				continue;
			}

			// remove the marker.
			delete_post_meta( $post_id, 'easy_language_text_language' );
		}

		// remove custom transients which are not set via Transient-object.
		delete_transient( 'easy_language_refresh_rewrite_rules' );

		// remove the list of texts skipped by the automatic simplification.
		delete_option( 'easy_language_automatic_simplification_skipped' );

		// delete switcher for classic menu.
		$query    = array(
			'post_type'      => EASY_LANGUAGE_CPT_SWITCHER,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		);
		$switcher = new WP_Query( $query );
		foreach ( $switcher->get_posts() as $post_id ) {
			wp_delete_post( absint( $post_id ), true );
		}

		// delete options.
		$options = array(
			EASY_LANGUAGE_OPTION_SIMPLIFICATION_RUNNING,
			EASY_LANGUAGE_OPTION_SIMPLIFICATION_COUNT,
			EASY_LANGUAGE_OPTION_SIMPLIFICATION_MAX,
			EASY_LANGUAGE_OPTION_SIMPLIFICATION_RESULTS,
			'easy_language_switcher_default',
			'easy_language_intro_step_2',
			'easy_language_icons',
			EASY_LANGUAGE_OPTION_DELETION_COUNT,
			EASY_LANGUAGE_OPTION_DELETION_MAX,
			EASY_LANGUAGE_OPTION_DELETION_RUNNING,
			'easy_language_source_languages',
		);
		foreach ( $options as $option ) {
			delete_option( $option );
		}

		// delete the object-specific simplification markers.
		foreach ( array( EASY_LANGUAGE_OPTION_SIMPLIFICATION_RUNNING, EASY_LANGUAGE_OPTION_SIMPLIFICATION_COUNT, EASY_LANGUAGE_OPTION_SIMPLIFICATION_MAX, EASY_LANGUAGE_OPTION_SIMPLIFICATION_RESULTS, 'easy_language_ability_user' ) as $marker ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- deletes the object-specific markers of this plugin (option name prefix + object ID), no WP API available to delete options by prefix
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE `option_name` LIKE %s', $wpdb->options, $wpdb->esc_like( $marker . '_' ) . '%' ) );
		}

		// delete the cached simplification process counts.
		delete_transient( Db::TRANSIENT_PROCESS_COUNTS );

		// schedule deaktivieren.
		wp_clear_scheduled_hook( 'easy_language_automatic_simplification' );
	}

	/**
	 * Add settings for this plugin.
	 *
	 * @return void
	 */
	public function add_settings(): void {
		// get the settings object.
		$settings_obj = Settings::get_instance()->get_settings_object();

		// get the settings page.
		$settings_page = $settings_obj->get_page( 'easy_language_settings' );

		// bail if the page is not available.
		if ( ! $settings_page instanceof Page ) {
			return;
		}

		// add tab.
		$general_tab = $settings_page->add_tab( 'easy_language_general', 30 );
		$general_tab->set_title( __( 'General Settings', 'easy-language' ) );

		// add section.
		$general_main_section = $general_tab->add_section( 'easy_language_general_section', 10 );
		$general_main_section->set_title( __( 'General Settings', 'easy-language' ) );

		/**
		 * Get all post-types in this project with support for title and editor
		 * as we need this for simplification.
		 */
		// collect them.
		$post_types = array();

		// get all the post-types with the necessary support.
		$post_types_with_editor_support = get_post_types_by_support( array( 'editor', 'title' ) );

		// loop through all of them.
		foreach ( $post_types_with_editor_support as $post_type ) {
			// get the post-type object.
			$post_type_obj = get_post_type_object( $post_type );

			// bail if post-type object could not be loaded.
			if ( ! $post_type_obj instanceof WP_Post_Type ) {
				continue;
			}

			// add label.
			if ( false !== $post_type_obj->show_ui && false !== $post_type_obj->public && 'attachment' !== $post_type_obj->name ) {
				$post_types[ $post_type ] = $post_type_obj->label;
			}
		}

		/**
		 * Filter possible post-types.
		 *
		 * @since 2.0.0 Available since 2.0.0.
		 *
		 * @param array<string,string> $post_types The list of possible post-types.
		 */
		$post_types = apply_filters( 'easy_language_possible_post_types', $post_types );

		// add setting.
		$setting = $settings_obj->add_setting( 'easy_language_post_types' );
		$setting->set_section( $general_main_section );
		$setting->set_type( 'array' );
		$setting->set_default(
			array(
				'page' => '1',
				'post' => '1',
			)
		);
		$field = new Checkboxes( $settings_obj );
		$field->set_title( __( 'Choose supported post-types', 'easy-language' ) );
		$field->set_options( $post_types );
		$field->set_sanitize_callback( array( $this, 'validate_checkboxes' ) );
		$setting->set_field( $field );

		/**
		 * Get the list of possible supported taxonomies.
		 */
		// collect them.
		$taxonomies = array();

		// get the possible taxonomies.
		$taxonomies_available = get_taxonomies();

		// loop through all of them.
		foreach ( $taxonomies_available as $taxonomy_name ) {
			// get the taxonomy object.
			$taxonomy = get_taxonomy( $taxonomy_name );

			// bail if the object could not be loaded.
			if ( ! $taxonomy instanceof WP_Taxonomy ) {
				continue;
			}

			// bail if taxonomy is not public or not in the backend menu.
			if ( ! $taxonomy->public || ! $taxonomy->show_in_menu ) {
				continue;
			}

			// add it to the list.
			$taxonomies[ $taxonomy_name ] = $taxonomy->label;
		}

		// add setting.
		$setting = $settings_obj->add_setting( 'easy_language_taxonomies' );
		$setting->set_section( $general_main_section );
		$setting->set_type( 'array' );
		$setting->set_default( array() );
		$field = new Checkboxes( $settings_obj );
		$field->set_title( __( 'Choose supported taxonomies', 'easy-language' ) );
		$field->set_options( $taxonomies );
		$field->set_sanitize_callback( array( $this, 'validate_checkboxes' ) );
		$setting->set_field( $field );

		// get active api for readonly-marker depending on active api.
		$active_api = Apis::get_instance()->get_active_api();
		$readonly   = true;
		if ( $active_api && false === $active_api->has_settings() ) {
			$readonly = false;
		}

		$languages = array();
		foreach ( Languages::get_instance()->get_possible_target_languages( true ) as $key => $settings ) {
			$languages[ $key ] = $settings['label'];
		}

		// add setting.
		$setting = $settings_obj->add_setting( 'easy_language_languages' );
		$setting->set_section( $general_main_section );
		$setting->set_type( 'array' );
		$setting->set_default( array() );
		$field = new Checkboxes( $settings_obj );
		$field->set_title( __( 'Choose languages', 'easy-language' ) );
		/* translators: %1$s will be replaced by the settings-URL for the active API */
		$field->set_description( ( $readonly && $active_api ) ? sprintf( __( 'Go to <a href="%1$s">API-settings</a> to choose the languages you want to use.', 'easy-language' ), esc_url( $active_api->get_settings_url() ) ) : __( 'Choose the language you want to use for simplifications of texts.', 'easy-language' ) );
		$field->set_options( $languages );
		$field->set_readonly( $readonly );
		$field->set_sanitize_callback( array( $this, 'change_languages' ) );
		$setting->set_field( $field );

		// add setting.
		$setting = $settings_obj->add_setting( 'easy_language_state_on_deactivation' );
		$setting->set_section( $general_main_section );
		$setting->set_type( 'string' );
		$setting->set_default( 'draft' );
		$field = new Select( $settings_obj );
		$field->set_title( __( 'Set object state on plugin deactivation', 'easy-language' ) );
		$field->set_description( __( 'If the plugin is disabled, your simplified objects will get the state set here. If plugin is reactivated they will be set to their state before.<br><strong>Hint:</strong> During uninstallation all simplified objects will be deleted regardless of the setting here.', 'easy-language' ) );
		$field->set_options(
			array(
				'disabled' => __( 'Do not change anything', 'easy-language' ),
				'draft'    => __( 'Set to draft', 'easy-language' ),
				'trash'    => __( 'Set to trash', 'easy-language' ),
			)
		);
		$setting->set_field( $field );

		// add setting.
		$setting = $settings_obj->add_setting( 'easy_language_state_on_api_change' );
		$setting->set_section( $general_main_section );
		$setting->set_type( 'string' );
		$setting->set_default( 'draft' );
		$field = new Select( $settings_obj );
		$field->set_title( __( 'Set object state on API change', 'easy-language' ) );
		$field->set_description( __( 'If the API is changed, set all objects of the former API to the state set here.', 'easy-language' ) );
		$field->set_options(
			array(
				'disabled' => __( 'Do not change anything', 'easy-language' ),
				'draft'    => __( 'Set to draft', 'easy-language' ),
				'trash'    => __( 'Set to trash', 'easy-language' ),
			)
		);
		$setting->set_field( $field );

		// add setting.
		$permalink_setting = $settings_obj->add_setting( 'easy_language_generate_permalink' );
		$permalink_setting->set_section( $general_main_section );
		$permalink_setting->set_default( 1 );
		$field = new Checkbox( $settings_obj );
		$field->set_title( __( 'Generate permalink for translated objects', 'easy-language' ) );
		$field->set_description( __( 'If enabled an individual permalink will be generated from title after simplification of the title.', 'easy-language' ) );
		$permalink_setting->set_field( $field );

		// add section.
		$automatic_section = $general_tab->add_section( 'general_automatic_section', 20 );
		$automatic_section->set_title( __( 'Automatic Settings', 'easy-language' ) );

		// add setting.
		$automatic_simplification_setting = $settings_obj->add_setting( 'easy_language_automatic_simplification_enabled' );
		$automatic_simplification_setting->set_section( $automatic_section );
		$automatic_simplification_setting->set_default( 1 );
		$field = new Checkbox( $settings_obj );
		$field->set_title( __( 'Enable automatic simplifications', 'easy-language' ) );
		$field->set_description( __( 'If enabled open simplifications will be run automatically in the intervall set below.', 'easy-language' ) );
		$automatic_simplification_setting->set_field( $field );

		// add setting.
		$setting = $settings_obj->add_setting( 'easy_language_automatic_item_count' );
		$setting->set_section( $automatic_section );
		$setting->set_show_in_rest( true );
		$setting->set_type( 'integer' );
		$setting->set_default( 6 );
		$field = new Number( $settings_obj );
		$field->set_title( __( 'Number of items per run', 'easy-language' ) );
		$field->set_description( __( 'The amount of items per automatic simplification run.', 'easy-language' ) );
		$field->add_depend( $automatic_simplification_setting, 1 );
		$setting->set_field( $field );

		// add setting.
		$setting = $settings_obj->add_setting( 'easy_language_automatic_simplification' );
		$setting->set_section( $automatic_section );
		$setting->set_type( 'string' );
		$setting->set_default( 'easy_language_15minutly' );
		$field = new Select( $settings_obj );
		$field->set_title( __( 'Interval for automatic simplification', 'easy-language' ) );
		$field->set_description( __( 'Simplification are run automatically in this intervall.', 'easy-language' ) );
		$field->set_options( Intervals::get_instance()->get_intervals_for_settings() );
		$field->set_sanitize_callback( array( $this, 'set_automatic_interval' ) );
		$field->add_depend( $automatic_simplification_setting, 1 );
		$setting->set_field( $field );

		// add section.
		$frontend_section = $general_tab->add_section( 'settings_section_frontend', 30 );
		$frontend_section->set_title( __( 'Frontend Settings', 'easy-language' ) );

		// add setting.
		$setting = $settings_obj->add_setting( 'easy_language_switcher_link' );
		$setting->set_section( $frontend_section );
		$setting->set_show_in_rest( true );
		$setting->set_type( 'string' );
		$setting->set_default( 'hide_not_translated' );
		$field = new Radio( $settings_obj );
		$field->set_title( __( 'Choose link-mode for language switcher', 'easy-language' ) );
		$field->set_options(
			array(
				'do_not_link'         => array(
					'label'       => __( 'do not link translated pages', 'easy-language' ),
					'description' => __( 'The links in the switcher will general link to the language-specific homepage.', 'easy-language' ),
				),
				'link_translated'     => array(
					'label'       => __( 'link translated pages', 'easy-language' ),
					'description' => __( 'The Links in the switcher will link to the translated page. If a page is not translated, the link will target the language-specific homepage.', 'easy-language' ),
				),
				'hide_not_translated' => array(
					'label'       => __( 'do not link not translated pages', 'easy-language' ),
					'description' => __( 'The Links in the switcher will link to the translated page. If a page is not translated, the link will not be visible.', 'easy-language' ),
				),
			)
		);
		$field->set_sanitize_callback( array( \easyLanguage\Plugin\Settings::get_instance(), 'sanitize_radio_as_string' ) );
		$setting->set_field( $field );

		// add setting.
		$setting = $settings_obj->add_setting( 'easy_language_switcher_compatibility' );
		$setting->set_section( $frontend_section );
		$setting->set_show_in_rest( true );
		$setting->set_type( 'integer' );
		$setting->set_default( 0 );
		$field = new Checkbox( $settings_obj );
		$field->set_title( __( 'Compatibility mode for language switchers', 'easy-language' ) );
		$field->set_description( __( 'If enabled, language switchers created before version 4.0.0 keep their previous output: shortcodes, Elementor widgets and blocks show links to not simplified pages, even if the link-mode hides them. Disable this to let all language switchers follow the link-mode. Newly added blocks always follow the link-mode.', 'easy-language' ) );
		$setting->set_field( $field );

		// get the advanced tab.
		$advanced_tab = $settings_page->get_tab( 'advanced' );

		// bail if the tab could not be found.
		if ( ! $advanced_tab instanceof Tab ) {
			return;
		}

		// get the advanced section.
		$advanced_section = $advanced_tab->get_section( 'advanced_main' );

		// bail if the section could not be found.
		if ( ! $advanced_section instanceof Section ) {
			return;
		}

		// add setting.
		$setting = $settings_obj->add_setting( 'easy_language_show_debug_info' );
		$setting->set_section( $advanced_section );
		$setting->set_default( 1 );
		$field = new Checkbox( $settings_obj );
		$field->set_title( __( 'Show debug info', 'easy-language' ) );
		$field->set_description( __( 'When activated, you can see, which texts would be simplified for each object.', 'easy-language' ) );
		$setting->set_field( $field );
	}

	/**
	 * Return languages this plugin would support.
	 *
	 * @return array<string,mixed>
	 */
	public function get_supported_languages(): array {
		$settings_language = (array) get_option( 'easy_language_languages', array() );
		if ( empty( $settings_language ) ) {
			$settings_language = array();
		}
		return $settings_language;
	}

	/**
	 * Add row actions to show simplification-options and -state per object for plugin "Nested Pages".
	 *
	 * @param array<string> $actions The possible actions for posts.
	 * @param WP_Post       $post The post-object.
	 *
	 * @return array<string>
	 */
	public function add_post_row_action( array $actions, WP_Post $post ): array {
		// get post-object.
		$post_object = new Post_Object( $post->ID );

		// get pagebuilder.
		$page_builder = $post_object->get_page_builder();

		// bail if page builder is unknown.
		if ( ! $page_builder ) {
			return $actions;
		}

		// get active API.
		$api_obj = Apis::get_instance()->get_active_api();

		// bail if no API is active.
		if ( ! $api_obj ) {
			return $actions;
		}

		// get actual supported languages.
		foreach ( Languages::get_instance()->get_active_languages() as $language_code => $settings ) {
			// check if this object is already translated in this language.
			if ( false !== $post_object->is_simplified_in_language( $language_code ) ) {

				// do not show anything if the used page builder plugin is not available.
				if ( false === $page_builder->is_active() ) {
					/* translators: %1$s will be replaced by the name of the PageBuilder (like Elementor) */
					$actions[ 'easy-language-' . $language_code ] = '<span class="dashicons dashicons-warning easy-dialog-for-wordpress" data-dialog="' . esc_attr( Helper::get_dialog_for_unavailable_page_builder( $post_object, $page_builder ) ) . '" title="' . esc_attr( sprintf( esc_html__( 'Used page builder %1$s not available', 'easy-language' ), esc_html( $page_builder->get_name() ) ) ) . '"></span>';
				} else {
					// create link to edit the simplification post.
					$edit_translation = $page_builder->get_edit_link();

					// show link to add simplification for this language.
					$actions[ 'easy-language-' . $language_code ] = '<a href="' . esc_url( $edit_translation ) . '"><i class="dashicons dashicons-edit"></i> ' . esc_html( $settings['label'] ) . '</a>';
				}
			} else {
				// create link to simplify this post.
				$create_translation = $post_object->get_simplification_link( $language_code );

				// define dialog for click on simplify-link.
				$dialog = array(
					/* translators: %1$s will be replaced by the object-title */
					'title'   => sprintf( __( 'Add simplification for %1$s', 'easy-language' ), esc_html( $post_object->get_title() ) ),
					'texts'   => array(
						/* translators: %1$s will be replaced by the object-type-name (e.g. post or page), %2$s will be replaced by the API-title */
						'<p>' . sprintf( __( 'Please decide how you want to proceed to simplify this %1$s.<br>Note that the use of the API %2$s may incur costs.', 'easy-language' ), esc_html( $post_object->get_type_name() ), esc_html( $api_obj->get_title() ) ) . '</p>',
					),
					'buttons' => array(
						array(
							'action'  => 'easy_language_add_simplification_object(' . absint( $post_object->get_id() ) . ', "' . $post_object->get_type() . '", "' . esc_attr( $language_code ) . '", "auto", true );',
							'variant' => 'primary',
							/* translators: %1$s will be replaced by the API-title */
							'text'    => sprintf( __( 'Simplify now via %1$s', 'easy-language' ), esc_html( $api_obj->get_title() ) ),
						),
						array(
							'action'  => 'easy_language_add_simplification_object(' . absint( $post_object->get_id() ) . ', "' . $post_object->get_type() . '", "' . esc_attr( $language_code ) . '", "manually", ' . $api_obj->is_configured() . ' );',
							'variant' => 'secondary',
							/* translators: %1$s will be replaced by the object-type-name (e.g. post or page) */
							'text'    => sprintf( __( 'Just add %1$s', 'easy-language' ), esc_html( $post_object->get_type_name() ) ),
						),
						array(
							'action' => 'closeDialog();',
							'text'   => __( 'Cancel', 'easy-language' ),
						),
					),
				);

				/**
				 * Filter the dialog.
				 *
				 * @since 2.0.0 Available since 2.0.0.
				 *
				 * @param array $dialog The dialog configuration.
				 * @param Api_Base $api_obj The used API as object.
				 * @param Post_Object $post_object The Post as object.
				 */
				$dialog = apply_filters( 'easy_language_first_simplify_dialog', $dialog, $api_obj, $post_object );

				// show link to add simplification for this language.
				$actions[ 'easy-language-' . $language_code ] = '<a href="' . esc_url( $create_translation ) . '" class="easy-dialog-for-wordpress" data-dialog="' . esc_attr( Helper::get_json( $dialog ) ) . '"><i class="dashicons dashicons-plus"></i> ' . esc_html( $settings['label'] ) . '</a>';
			}
		}

		// return resulting list of actions.
		return $actions;
	}

	/**
	 * Return our own object for given WP-object.
	 *
	 * @param array<int|string,mixed>|WP_Post|WP_Post_Type|WP_Term|WP_User|null $wp_object The WP-object.
	 * @param int                                                               $id The ID of the WP-object.
	 *
	 * @return Objects|false
	 */
	public function get_object_by_wp_object( array|WP_Post|WP_Post_Type|WP_Term|WP_User|null $wp_object, int $id ): Objects|false {
		// bail if original object is null.
		if ( is_null( $wp_object ) ) {
			return false;
		}

		// bail if original object is not an object.
		if ( ! is_object( $wp_object ) ) {
			return false;
		}

		// get the object.
		$object = match ( get_class( $wp_object ) ) {
			'WP_Post' => new Post_Object( $id ),
			default => false,
		};

		/**
		 * Filter the resulting easy language object.
		 *
		 * @since 2.0.0 Available since 2.0.0.
		 *
		 * @param Objects|false $object The easy language object to filter (e.g. WP_Post).
		 * @param array|WP_Post|WP_Post_Type|WP_Term|WP_User|null $wp_object The original WP object.
		 * @param int $id The ID of the object.
		 */
		return apply_filters( 'easy_language_get_object_by_wp_object', $object, $wp_object, $id );
	}

	/**
	 * Add filter for our supported post-types to get changed contents.
	 *
	 * @return void
	 */
	public function add_posts_filter(): void {
		// get called post_type.
		$called_post_type = filter_input( INPUT_GET, 'post_type', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		if ( is_null( $called_post_type ) ) {
			$called_post_type = 'post';
		}

		// get supported post-types.
		$post_types = $this->get_supported_post_types();
		foreach ( $post_types as $post_type => $enabled ) {
			if ( $post_type === $called_post_type && 1 === absint( $enabled ) ) {
				$selected_option = filter_input( INPUT_GET, 'admin_filter_easy_language_changed', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
				if ( is_null( $selected_option ) ) {
					$selected_option = '';
				}
				?>
				<!--suppress HtmlFormInputWithoutLabel -->
				<select name="admin_filter_easy_language_changed">
					<option value=""><?php echo esc_html__( 'Filter easy language', 'easy-language' ); ?></option>
					<option value="translated"<?php echo ( 'translated' === $selected_option ) ? ' selected="selected"' : ''; ?>><?php echo esc_html__( 'show translated content', 'easy-language' ); ?></option>
					<option value="not_translated"<?php echo ( 'not_translated' === $selected_option ) ? ' selected="selected"' : ''; ?>><?php echo esc_html__( 'show not translated content', 'easy-language' ); ?></option>
					<option value="changed"<?php echo ( 'changed' === $selected_option ) ? ' selected="selected"' : ''; ?>><?php echo esc_html__( 'show changed content', 'easy-language' ); ?></option>
					<option value="not_changed"<?php echo ( 'not_changed' === $selected_option ) ? ' selected="selected"' : ''; ?>><?php echo esc_html__( 'show not changed content', 'easy-language' ); ?></option>
				</select>
				<?php
			}
		}
	}

	/**
	 * Filter for simplified content in table-list.
	 *
	 * @param WP_Query $query The query-object.
	 *
	 * @return void
	 */
	public function posts_filter( WP_Query $query ): void {
		global $pagenow;

		$selected_option = filter_input( INPUT_GET, 'admin_filter_easy_language_changed', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		if ( is_null( $selected_option ) ) {
			$selected_option = '';
		}

		// do not change anything if this is not the main query, our filter-var is not set or this is not edit.php.
		if ( 'edit.php' !== $pagenow || empty( $selected_option ) || false === $query->is_main_query() ) {
			return;
		}

		// get called post-type.
		$called_post_type = filter_input( INPUT_GET, 'post_type', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		if ( is_null( $called_post_type ) ) {
			$called_post_type = 'post';
		}

		// get supported post-types.
		$post_types = $this->get_supported_post_types();
		foreach ( $post_types as $post_type => $enabled ) {
			if ( $post_type === $called_post_type && 1 === absint( $enabled ) ) {
				// hint: the meta_query set here will be merged with the one from hide_simplified_posts().
				switch ( $selected_option ) {
					case 'translated':
						// get all objects WITH translation-objects.
						$query->set(
							'meta_query',
							array(
								array(
									'key'     => 'easy_language_simplified_in',
									'compare' => 'EXISTS',
								),
							)
						);
						break;
					case 'not_translated':
						// get all objects WITHOUT translation-objects.
						$query->set(
							'meta_query',
							array(
								'relation' => 'AND',
								array(
									'key'     => 'easy_language_simplified_in',
									'compare' => 'NOT EXISTS',
								),
								array(
									'key'     => 'easy_language_simplification_original_id',
									'compare' => 'NOT EXISTS',
								),
							)
						);
						break;
					case 'changed':
						// get all objects which has been changed its content.
						$meta_query = array(
							'relation' => 'OR',
						);
						foreach ( Languages::get_instance()->get_active_languages() as $language_code => $settings ) {
							$meta_query[] = array(
								'relation' => 'AND',
								array(
									'key'     => 'easy_language_' . $language_code . '_changed',
									'compare' => 'EXISTS',
								),
								array(
									'key'     => 'easy_language_simplified_in',
									'compare' => 'EXISTS',
								),
							);
						}
						$query->set( 'meta_query', array( $meta_query ) );
						break;
					case 'not_changed':
						// get all objects which has NOT been changed its content.
						$meta_query = array(
							'relation' => 'OR',
						);
						foreach ( Languages::get_instance()->get_active_languages() as $language_code => $settings ) {
							$meta_query[] = array(
								'relation' => 'AND',
								array(
									'key'     => 'easy_language_' . $language_code . '_changed',
									'compare' => 'NOT EXISTS',
								),
								array(
									'key'     => 'easy_language_simplified_in',
									'compare' => 'EXISTS',
								),
							);
						}
						$query->set( 'meta_query', array( $meta_query ) );
						break;
				}
			}
		}
	}

	/**
	 * Add our languages as filter-views in lists of supported post-types.
	 *
	 * @param array<string,string> $views List of views.
	 *
	 * @return array<string,string>
	 */
	public function add_post_type_view( array $views ): array {
		// bail if 'get_current_screen' is unknown.
		if ( ! function_exists( 'get_current_screen' ) ) {
			return $views;
		}

		// get screen.
		$screen = get_current_screen();

		// bail if screen could not be loaded.
		if ( ! $screen ) {
			return $views;
		}

		// get called post_type.
		$post_type = $screen->post_type;

		// get called post-type.
		$requested_lang = filter_input( INPUT_GET, 'lang', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		if ( is_null( $requested_lang ) ) {
			$requested_lang = '';
		}

		// loop through active languages and add them to the filter.
		foreach ( Languages::get_instance()->get_active_languages() as $language_code => $settings ) {
			// define filter-url.
			$url = add_query_arg(
				array(
					'post_type' => $post_type,
					'lang'      => $language_code,
				),
				get_admin_url() . 'edit.php'
			);

			// mark the filter as active if it is used.
			$class = '';
			if ( $language_code === $requested_lang ) {
				$class = 'current';
			}

			// add the filter to the list.
			$views[ 'easy-language-' . $language_code ] = '<a href="' . esc_url( $url ) . '" class="' . esc_attr( $class ) . '">' . esc_html( $settings['label'] ) . '</a>';
		}
		return $views;
	}

	/**
	 * Run simplification via AJAX.
	 *
	 * Output-Format: count-of-simplifications;count-of-total-simplifications;running-marker;result-as-easy-dialog-for-wordpress-array
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function run_simplification_via_ajax(): void {
		// check nonce.
		check_ajax_referer( 'easy-language-run-simplification-nonce', 'nonce' );

		// bail if capability is not given.
		if ( ! current_user_can( 'edit_el_simplifier' ) ) {
			return;
		}

		// get the object-id from the request.
		$object_id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;

		// get the object-type from the request.
		$object_type = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : 0;

		if ( ! empty( $object_type ) && absint( $object_id ) > 0 ) {
			// get object.
			$object = Helper::get_object( $object_id, $object_type );

			// bail if the object is not a simplified object or the user is not allowed to edit it.
			if ( false === $object || ! $object->is_simplified() || ! $this->current_user_can_edit_object( $object_id, (string) $object_type ) ) {
				// Log event.
				/* translators: %1$d will be replaced by an ID, %2$s by a type name. */
				Log::get_instance()->add_log( sprintf( __( 'Requested object %1$d (%2$s) is not intended to be simplified.', 'easy-language' ), $object_id, $object_type ), 'error' );

				// collect return array.
				$return = array(
					1,
					1,
					0,
					array(
						'className' => 'wp-dialog-error',
						'title'     => __( 'Error', 'easy-language' ),
						'texts'     => array(
							'<p>' . __( 'Requested object is not intended to be simplified!', 'easy-language' ) . '</p>',
						),
						'buttons'   => array(
							array(
								'action'  => 'closeDialog();',
								'variant' => 'primary',
								'text'    => __( 'OK', 'easy-language' ),
							),
						),
					),
				);
				wp_send_json( $return );
			}

			// get active API as an object.
			$api_obj = Apis::get_instance()->get_active_api();

			// bail if no API is activated.
			if ( ! $api_obj instanceof Api_Base ) {
				// Log event.
				Log::get_instance()->add_log( __( 'No API active for simplification of texts.', 'easy-language' ), 'error' );

				// collect return array.
				$return = array(
					1,
					1,
					0,
					array(
						'className' => 'wp-dialog-error',
						'title'     => __( 'Error', 'easy-language' ),
						'texts'     => array(
							'<p>' . __( 'No API activated!', 'easy-language' ) . '</p>',
						),
						'buttons'   => array(
							array(
								'action'  => 'closeDialog();',
								'variant' => 'primary',
								'text'    => __( 'OK', 'easy-language' ),
							),
						),
					),
				);
				wp_send_json( $return );
			}

			// get info if this is a simplification-initialization.
			$initialization = isset( $_POST['initialization'] ) ? filter_var( wp_unslash( $_POST['initialization'] ), FILTER_VALIDATE_BOOLEAN ) : false;

			// do not start a simplification if the quota of the API is used up.
			if ( $initialization && Helper::is_quota_used_up( $api_obj ) ) {
				/* translators: %1$d will be replaced by an ID, %2$s by a type name, %3$s by the API title. */
				Log::get_instance()->add_log( sprintf( __( 'Simplification of %1$d (%2$s) canceled as the quota of %3$s is used up.', 'easy-language' ), $object_id, $object_type, $api_obj->get_title() ), 'error' );

				// collect return array.
				$return = array(
					1,
					1,
					0,
					array(
						'className' => 'wp-dialog-error',
						'title'     => __( 'Quota used up', 'easy-language' ),
						'texts'     => array(
							/* translators: %1$s will be replaced by the API title. */
							'<p>' . sprintf( __( '<strong>The quota of %1$s is used up.</strong><br>Nothing has been simplified.', 'easy-language' ), esc_html( $api_obj->get_title() ) ) . '</p>',
						),
						'buttons'   => array(
							array(
								'action'  => 'location.reload();',
								'variant' => 'primary',
								'text'    => __( 'OK', 'easy-language' ),
							),
						),
					),
				);
				wp_send_json( $return );
			}

			// run simplification of X text-entries on the given object.
			$object->process_simplifications( $api_obj->get_simplifications_obj(), $api_obj->get_active_language_mapping(), absint( get_option( 'easy_language_api_text_limit_per_process', 1 ) ), $initialization );

			// get running simplifications.
			$running_simplifications = $object->get_marker_during_simplification( EASY_LANGUAGE_OPTION_SIMPLIFICATION_RUNNING );

			// get max value for running simplifications.
			$max_simplifications = $object->get_marker_during_simplification( EASY_LANGUAGE_OPTION_SIMPLIFICATION_MAX );

			// get count value for running simplifications.
			$count_simplifications = $object->get_marker_during_simplification( EASY_LANGUAGE_OPTION_SIMPLIFICATION_COUNT );

			// get the result (if set).
			$results = $object->get_marker_during_simplification( EASY_LANGUAGE_OPTION_SIMPLIFICATION_RESULTS );

			// check if all values are available and return the general error if not.
			if ( is_null( $count_simplifications ) || is_null( $max_simplifications ) || is_null( $running_simplifications ) || is_null( $results ) ) {
				/* translators: %1$s will be replaced by the API title. */
				$error_message = sprintf( '<p>' . __( 'Error: Simplification failed with %1$s:', 'easy-language' ) . '</p>', esc_html( $api_obj->get_title() ) ) . '<ul>';
				if ( is_null( $count_simplifications ) ) {
					$error_message .= '<li>' . __( 'counting failed', 'easy-language' ) . '</li>';
				}
				if ( is_null( $max_simplifications ) ) {
					$error_message .= '<li>' . __( 'max value failed', 'easy-language' ) . '</li>';
				}
				if ( is_null( $running_simplifications ) ) {
					$error_message .= '<li>' . __( 'running marker failed', 'easy-language' ) . '</li>';
				}
				if ( is_null( $results ) ) {
					$error_message .= '<li>' . __( 'no result returned', 'easy-language' ) . '</li>';
				}
				$error_message .= '</ul>';

				// Log event.
				/* translators: %1$d will be replaced by an ID, %2$s by a type name. */
				Log::get_instance()->add_log( sprintf( __( 'Simplification of %1$d (%2$s) run in an error: ', 'easy-language' ), $object_id, $object_type ) . $error_message, 'error' );

				// collect return array for this error.
				$return = array(
					1,
					1,
					0,
					array(
						'className' => 'wp-dialog-error',
						'title'     => __( 'Error', 'easy-language' ),
						'texts'     => array(
							/* translators: %1$s will be replaced by the support-URL */
							'<p>' . sprintf( __( '<strong>This error should never happen!</strong> Please contact the <a href="%1$s" target="_blank">support forum (open new window)</a> about the following error:', 'easy-language' ), esc_url( Helper::get_plugin_support_url() ) ) . '</p>',
							$error_message,
						),
						'buttons'   => array(
							array(
								'action'  => 'location.reload();',
								'variant' => 'primary',
								'text'    => __( 'OK', 'easy-language' ),
							),
						),
					),
				);

				// return results.
				wp_send_json( $return );
			}

			// collect return array.
			$return = array(
				absint( $count_simplifications ),
				absint( $max_simplifications ),
				absint( $running_simplifications ),
				$results,
			);
			wp_send_json( $return );
		}

		// return general error.
		$return = array(
			1,
			1,
			0,
			array(
				'className' => 'wp-dialog-error',
				'title'     => __( 'Error', 'easy-language' ),
				'texts'     => array(
					'<p>' . __( 'Faulty simplification request!', 'easy-language' ) . '</p>',
				),
				'buttons'   => array(
					array(
						'action'  => 'closeDialog();',
						'variant' => 'primary',
						'text'    => __( 'OK', 'easy-language' ),
					),
				),
			),
		);
		wp_send_json( $return );
	}

	/**
	 * Remove simplified pages from get_pages-result.
	 *
	 * @param array<integer,WP_Post> $pages The list of pages.
	 *
	 * @return array<integer,WP_Post>
	 */
	public function remove_simplified_pages( array $pages ): array {
		foreach ( $pages as $index => $page ) {
			$post_obj = new Post_Object( $page->ID );
			if ( $post_obj->is_simplified() ) {
				unset( $pages[ $index ] );
			}
		}
		return $pages;
	}

	/**
	 * Embed simplification-related scripts, which are also used by some PageBuilders.
	 *
	 * @return void
	 * @noinspection PhpUnused
	 */
	public function get_simplifications_scripts(): void {
		// bail if actual language is not in possible source language list.
		$source_languages = Languages::get_instance()->get_possible_source_languages();
		if ( empty( $source_languages[ Helper::get_wp_lang() ] ) ) {
			return;
		}

		// backend-simplifications-JS.
		wp_enqueue_script(
			'easy-language-simplifications',
			plugins_url( '/admin/simplifications.js', EASY_LANGUAGE ),
			array( 'jquery', 'easy-dialog-for-wordpress', 'wp-i18n' ),
			Helper::get_file_version( plugin_dir_path( EASY_LANGUAGE ) . '/admin/simplifications.js' ),
			true
		);

		// add php-vars to our simplifications-js-script.
		wp_localize_script(
			'easy-language-simplifications',
			'easyLanguageSimplificationJsVars',
			array(
				'ajax_url'                               => admin_url( 'admin-ajax.php' ),
				'add_simplification_nonce'               => wp_create_nonce( 'easy-language-add-simplification-nonce' ),
				'run_simplification_nonce'               => wp_create_nonce( 'easy-language-run-simplification-nonce' ),
				'set_simplification_prevention_nonce'    => wp_create_nonce( 'easy-language-set-simplification-prevention-nonce' ),
				'ignore_processing_simplification_nonce' => wp_create_nonce( 'easy-language-ignore-processing-simplification-nonce' ),
				'reset_processing_simplification_nonce'  => wp_create_nonce( 'easy-language-reset-processing-simplification-nonce' ),
				'debug_info_nonce'                       => wp_create_nonce( 'easy-language-get-debug-info' ),
			)
		);
	}

	/**
	 * Embed styles in frontend (for classic themes).
	 *
	 * @return void
	 */
	public function wp_enqueue_scripts(): void {
		wp_enqueue_style(
			'easy-language',
			Helper::get_plugin_url() . 'css/style.css',
			array(),
			Helper::get_file_version( Helper::get_plugin_path() . '/css/style.css' )
		);
	}

	/**
	 * Validate the multiple checkbox settings.
	 *
	 * @param array<string>|null $values The possible values.
	 *
	 * @return array<string>
	 */
	public function validate_checkboxes( array|null $values ): array {
		if ( is_null( $values ) ) {
			$values = array();
		}
		return $values;
	}

	/**
	 * Show quota hint in backend tables for post-type-objects.
	 *
	 * @param Api_Base $api_obj The used API.
	 *
	 * @return void
	 */
	public function show_quota_hint( Api_Base $api_obj ): void {
		$quota_array   = $api_obj->get_quota();
		$quota_percent = 0;
		if ( ! empty( $quota_array['character_limit'] ) && $quota_array['character_limit'] > 0 ) {
			$quota_percent = absint( $quota_array['character_spent'] ) / absint( $quota_array['character_limit'] );
		}

		$min_percent = 0.8;
		/**
		 * Hook for minimal quota percent.
		 *
		 * @since 2.0.0 Available since 2.0.0.
		 *
		 * @param float $min_percent Minimal percent for quota warning.
		 */
		$min_percent = apply_filters( 'easy_language_quota_percent', $min_percent );

		if ( $quota_percent > $min_percent ) {
			/* translators: %1$d will be replaced by a percentage value between 0 and 100. */
			echo '<span class="dashicons dashicons-info-outline" title="' . esc_attr( sprintf( __( 'Quota for the used API is used for %1$d%%!', 'easy-language' ), round( (float) $quota_percent * 100 ) ) ) . '"></span>';
		}
	}

	/**
	 * Initialize the permalink refresh if languages changing.
	 *
	 * @param array<string>|null $value The new language-strings as a list.
	 *
	 * @return array<string>|null
	 */
	public function change_languages( array|null $value ): array|null {
		$value = \easyLanguage\Plugin\Settings::get_instance()->sanitize_checkboxes( $value );
		Rewrite::get_instance()->set_refresh();
		return $value;
	}

	/**
	 * Return the list of active languages this plugin is using atm.
	 *
	 * @return array<string,string>
	 */
	public function get_active_languages(): array {
		return $this->get_supported_languages();
	}

	/**
	 * Add marker on the body-element.
	 *
	 * @param string $classes List of classes as string.
	 * @return string
	 * @noinspection PhpUnused
	 */
	public function add_body_class( string $classes ): string {
		if ( 1 === absint( get_option( 'easy_language_intro_step_2', 0 ) ) ) {
			$classes .= ' easy-language-intro-step-2';
		}
		return $classes;
	}

	/**
	 * Dismiss intro step 2.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function dismiss_intro_step_2(): void {
		// check nonce.
		check_ajax_referer( 'easy-language-dismiss-intro-step-2', 'nonce' );

		// bail if capability is not granted.
		if ( ! current_user_can( Settings::get_instance()->get_settings_object()->get_capability() ) ) {
			return;
		}

		// hide pointer.
		update_option( 'easy_language_intro_step_2', 2 );
	}

	/**
	 * Remove the intro step 2 if one of our supported post type table views are loaded.
	 *
	 * @param WP_Screen $screen The requested wp backend screen.
	 *
	 * @return void
	 */
	public function screen_actions( WP_Screen $screen ): void {
		// bail if none of our supported post types is called.
		if ( ! $this->is_post_type_supported( $screen->post_type ) ) {
			return;
		}

		// delete the transient for API change.
		Transients::get_instance()->get_transient_by_name( 'easy_language_api_changed' )->delete();

		// if step 2 of the intro is run, set it to has been run.
		if ( 1 === absint( get_option( 'easy_language_intro_step_2', 0 ) ) ) {
			update_option( 'easy_language_intro_step_2', 2 );
		}
	}

	/**
	 * Delete the simplified data.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function deletion_simplified_data(): void {
		// check nonce.
		check_ajax_referer( 'easy-language-delete-data-nonce', 'nonce' );

		// bail if capability is not given.
		if ( ! current_user_can( Settings::get_instance()->get_settings_object()->get_capability() ) ) {
			return;
		}

		// bail if deletion is already running.
		if ( $this->is_deletion_running() ) {
			// Log event.
			Log::get_instance()->add_log( __( 'Deletion of simplified texts is already running.', 'easy-language' ), 'error' );

			// do nothing more.
			return;
		}

		// set this as running with the actual timestamp.
		update_option( EASY_LANGUAGE_OPTION_DELETION_RUNNING, time(), false );

		try {
			// get the IDs of all simplified text-entries.
			$entry_ids = Db::get_instance()->get_entry_ids();

			// set max entry count.
			update_option( EASY_LANGUAGE_OPTION_DELETION_MAX, count( $entry_ids ), false );

			// set counter to 0.
			update_option( EASY_LANGUAGE_OPTION_DELETION_COUNT, 0, false );

			// counter for deleted entries.
			$count = 0;

			// loop through the entries in batches and delete them.
			foreach ( array_chunk( $entry_ids, 100 ) as $batch ) {
				foreach ( $batch as $entry_id ) {
					// delete the entry.
					$entry = new Text( $entry_id );
					$entry->delete();
					++$count;

					// log this event.
					/* translators: %1$d wll be replaced by an ID. */
					Log::get_instance()->add_log( sprintf( __( 'Text %1$d deleted', 'easy-language' ), $entry_id ), 'success' );
				}

				// update counter.
				update_option( EASY_LANGUAGE_OPTION_DELETION_COUNT, $count, false );

				// update the running marker to show that the deletion is still alive.
				update_option( EASY_LANGUAGE_OPTION_DELETION_RUNNING, time(), false );
			}
		} finally {
			// remove running marker, also on errors.
			delete_option( EASY_LANGUAGE_OPTION_DELETION_RUNNING );
		}
	}

	/**
	 * Return whether a deletion of simplified data is actually running.
	 *
	 * A running marker older than 10 minutes is handled as orphaned.
	 *
	 * @return bool
	 */
	private function is_deletion_running(): bool {
		// get the running marker, which is the timestamp of the last activity.
		$running = absint( get_option( EASY_LANGUAGE_OPTION_DELETION_RUNNING, 0 ) );

		// bail if no deletion is running.
		if ( 0 === $running ) {
			return false;
		}

		// return whether the marker is not orphaned.
		return ( time() - $running ) < 10 * MINUTE_IN_SECONDS;
	}

	/**
	 * Return info about deletion of simplified data.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function get_info_about_deletion_of_simplified_data(): void {
		// check nonce.
		check_ajax_referer( 'easy-language-get-delete-data-nonce', 'nonce' );

		// bail if capability is not given.
		if ( ! current_user_can( Settings::get_instance()->get_settings_object()->get_capability() ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}

		// get running deletion.
		$running_deletion = $this->is_deletion_running() ? 1 : 0;

		// get max value for running deletion.
		$max_deletions = get_option( EASY_LANGUAGE_OPTION_DELETION_MAX, 0 );

		// get count value for running deletion.
		$count_deletion = get_option( EASY_LANGUAGE_OPTION_DELETION_COUNT, 0 );

		// collect return value.
		echo absint( $count_deletion ) . ';' . absint( $max_deletions ) . ';' . absint( $running_deletion );

		// end the request.
		wp_die();
	}

	/**
	 * Reset processing simplifications of the given object to 'to_simplify'.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function ajax_reset_processing_simplification(): void {
		// check nonce.
		check_ajax_referer( 'easy-language-reset-processing-simplification-nonce', 'nonce' );

		// bail if capability is not given.
		if ( ! current_user_can( 'edit_el_simplifier' ) ) {
			return;
		}

		// get the object-id from the request.
		$object_id = isset( $_POST['post'] ) ? absint( $_POST['post'] ) : 0;

		// get the object-type from the request.
		$object_type = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : '';

		// bail if the user is not allowed to edit this object.
		if ( ! $this->current_user_can_edit_object( $object_id, $object_type ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to edit this object.', 'easy-language' ) ), 403 );
		}

		if ( $object_id > 0 ) {
			$filter = array(
				'object_id'   => $object_id,
				'object_type' => $object_type,
				'state'       => 'processing',
			);

			// get all simplified entries.
			$entries = Db::get_instance()->get_entries( $filter );

			// loop through the results and set the state.
			foreach ( $entries as $entry ) {
				$entry->set_state( 'to_simplify' );
			}
		}
	}

	/**
	 * Set processing simplifications of the given object to 'ignore'.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function ajax_ignore_processing_simplification(): void {
		// check nonce.
		check_ajax_referer( 'easy-language-ignore-processing-simplification-nonce', 'nonce' );

		// bail if capability is not given.
		if ( ! current_user_can( 'edit_el_simplifier' ) ) {
			return;
		}

		// get the object-id from the request.
		$object_id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;

		// get the object-type from the request.
		$object_type = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : '';

		// bail if the user is not allowed to edit this object.
		if ( ! $this->current_user_can_edit_object( $object_id, $object_type ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to edit this object.', 'easy-language' ) ), 403 );
		}

		if ( absint( $object_id ) > 0 ) {
			$filter = array(
				'object_id'   => $object_id,
				'object_type' => $object_type,
				'state'       => 'processing',
			);

			// get all simplified entries.
			$entries = Db::get_instance()->get_entries( $filter );

			// loop through the results and set the state.
			foreach ( $entries as $entry ) {
				$entry->set_state( 'ignore' );
			}
		}
	}

	/**
	 * Run automatic simplification (or via CLI).
	 *
	 * @return void
	 */
	public function run_automatic_simplification(): void {
		// get marker if CLI is used.
		$is_cli = Helper::is_cli();

		// bail if automatic simplification is disabled and this is not called via WP CLI.
		if ( ! $is_cli && 1 !== absint( get_option( 'easy_language_automatic_simplification_enabled', 0 ) ) ) {
			return;
		}

		// get the API.
		$api_obj = Apis::get_instance()->get_active_api();

		// bail if no API is active.
		if ( false === $api_obj ) {
			return;
		}

		// bail if active API is not configured.
		if ( false === $api_obj->is_configured() ) {
			return;
		}

		// bail if the quota of the active API is used up (no request could be successful).
		if ( Helper::is_quota_used_up( $api_obj ) ) {
			return;
		}

		// get limit from settings.
		$limit = get_option( 'easy_language_automatic_item_count', 6 );

		// on WP CLI we are use an unlimited list of entries.
		if ( $is_cli ) {
			$limit = 0;
		}

		// bail if another run of the automatic simplification is still running (e.g. overlapping WP-Cron requests).
		// A lock is treated as orphaned after the max. time this run could need for all of its requests.
		$lock_timeout = $limit > 0 ? max( 10 * MINUTE_IN_SECONDS, ( absint( $limit ) + 1 ) * max( 1, absint( get_option( 'easy_language_api_timeout', 60 ) ) ) ) : HOUR_IN_SECONDS;
		if ( ! Lock::acquire( self::AUTOMATIC_SIMPLIFICATION_LOCK, $lock_timeout ) ) {
			return;
		}

		try {
			$this->run_automatic_simplification_entries( $api_obj, absint( $limit ) );
		} finally {
			// release the lock in every case.
			Lock::release( self::AUTOMATIC_SIMPLIFICATION_LOCK );
		}
	}

	/**
	 * Simplify the texts of the automatic simplification (the lock is set by run_automatic_simplification()).
	 *
	 * @param Api_Base $api_obj The active API.
	 * @param int      $limit Max count of texts to simplify, 0 for no limit.
	 *
	 * @return void
	 */
	private function run_automatic_simplification_entries( Api_Base $api_obj, int $limit ): void {
		// get the texts which could not be simplified in the last runs (e.g. language not supported by the API), to skip them for a day.
		$skipped_texts = get_option( 'easy_language_automatic_simplification_skipped', array() );
		if ( ! is_array( $skipped_texts ) ) {
			$skipped_texts = array();
		}
		$skipped_texts = array_filter(
			$skipped_texts,
			static function ( $timestamp ): bool {
				return absint( $timestamp ) > ( time() - DAY_IN_SECONDS );
			}
		);

		// get one text of a not locked, not prevented and actual not trashed object which should be simplified.
		// load as many additional texts as are skipped, so the skipped texts do not block the following texts.
		$query               = $this->get_filter_for_entries_to_simplify();
		$query['not_locked'] = true;
		$entries             = Db::get_instance()->get_entries( $query, array(), $limit > 0 ? absint( $limit ) + count( $skipped_texts ) : 0 );

		// bail if no text could be found.
		if ( empty( $entries ) ) {
			// save the cleaned list of skipped texts.
			update_option( 'easy_language_automatic_simplification_skipped', $skipped_texts, false );
			return;
		}

		// count the processed texts.
		$processed = 0;

		// loop through the results.
		foreach ( $entries as $entry ) {
			// bail if the limit of texts for this run is reached.
			if ( $limit > 0 && $processed >= absint( $limit ) ) {
				break;
			}

			// bail if this text could not be simplified in the last runs.
			if ( isset( $skipped_texts[ $entry->get_id() ] ) ) {
				continue;
			}

			// get the simplification objects where this text is been used.
			$simplification_objects = $entry->get_objects();

			// bail if no objects could be found.
			if ( empty( $simplification_objects ) ) {
				continue;
			}

			// get the first suitable object as we simplify this text only one time.
			$object = false;
			foreach ( $simplification_objects as $simplification_object ) {
				// get the object.
				$candidate = Helper::get_object( absint( $simplification_object['object_id'] ), $simplification_object['object_type'] );

				// bail if object could not be loaded.
				if ( ! $candidate instanceof Objects ) {
					continue;
				}

				// bail if this is not a simplified object.
				if ( ! $candidate->is_simplified() ) {
					continue;
				}

				// bail if this object is in trash.
				if ( 'trash' === $candidate->get_status() ) {
					continue;
				}

				// bail if automatic simplification is prevented for this object.
				if ( $candidate->is_automatic_mode_prevented() ) {
					continue;
				}

				// bail if a simplification of this object is running in another process (e.g. via AJAX) - it simplifies this text.
				if ( $candidate->is_simplification_running() ) {
					continue 2;
				}

				// use this object.
				$object = $candidate;
				break;
			}

			// bail if no suitable object could be found for this text.
			if ( ! $object instanceof Objects ) {
				continue;
			}

			// get the actual running marker to restore it after the simplification.
			$running_marker = $object->get_marker_during_simplification( EASY_LANGUAGE_OPTION_SIMPLIFICATION_RUNNING );

			// mark simplification for this object as running.
			$object->set_array_marker_during_simplification( EASY_LANGUAGE_OPTION_SIMPLIFICATION_RUNNING, time() );

			// call translation for the text on the object.
			$object->process_simplification( $api_obj->get_simplifications_obj(), $api_obj->get_active_language_mapping(), $entry );
			++$processed;

			// skip this text in the next runs if it is still to simplify (e.g. API error or language not supported).
			if ( 'to_simplify' === $entry->get_state() ) {
				$skipped_texts[ $entry->get_id() ] = time();
			}

			// restore the previous running marker to mark end of process.
			if ( ! is_string( $running_marker ) && ! is_int( $running_marker ) ) {
				$object->cleanup_simplification_marker( EASY_LANGUAGE_OPTION_SIMPLIFICATION_RUNNING );
			} else {
				$object->set_array_marker_during_simplification( EASY_LANGUAGE_OPTION_SIMPLIFICATION_RUNNING, $running_marker );
			}
		}

		// save the list of skipped texts.
		update_option( 'easy_language_automatic_simplification_skipped', $skipped_texts, false );
	}

	/**
	 * Add simplification of the given object via AJAX.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function add_simplification_by_ajax(): void {
		// check nonce.
		check_ajax_referer( 'easy-language-add-simplification-nonce', 'nonce' );

		// bail if capability is not given.
		if ( ! current_user_can( 'edit_el_simplifier' ) ) {
			return;
		}

		// prepare the answer.
		$return = array(
			'status' => 'error',
		);

		// get active api.
		$api_object = Apis::get_instance()->get_active_api();

		// bail if no API is active.
		if ( ! $api_object instanceof Api_Base ) {
			wp_send_json( $return );
		}

		// get the ID of the original object.
		$original_id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;

		// get the type for the original object.
		$original_type = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : '';

		// get language.
		$target_language = isset( $_POST['language'] ) ? sanitize_text_field( wp_unslash( $_POST['language'] ) ) : '';

		// bail if the user is not allowed to edit the original object.
		if ( ! $this->current_user_can_edit_object( $original_id, $original_type ) ) {
			wp_send_json_error(
				array(
					'status'  => 'error',
					'message' => __( 'You are not allowed to simplify this object.', 'easy-language' ),
				),
				403
			);
		}

		// get language for output its title.
		$languages = Languages::get_instance()->get_active_languages();

		// bail if the target language is not active.
		if ( empty( $languages[ $target_language ] ) ) {
			wp_send_json_error(
				array(
					'status'  => 'error',
					'message' => __( 'The requested language is not active.', 'easy-language' ),
				),
				400
			);
		}

		if ( $original_id > 0 && ! empty( $original_type ) ) {
			// get the object.
			$object = Helper::get_object( $original_id, $original_type );

			// bail if the object could not be loaded.
			if ( ! $object instanceof Objects ) {
				// return result.
				wp_send_json( $return );
			}

			// get the copied simplified object.
			$copy_obj = $object->add_simplification_object( $target_language, $api_object, false );

			// bail if the copy does not load.
			if ( ! $copy_obj instanceof Objects ) {
				// return result.
				wp_send_json( $return );
			}

			// get simplification-list-url.
			$simplification_list_url = add_query_arg(
				array(
					'page'   => 'easy_language_settings',
					'tab'    => 'simplified_texts',
					'subtab' => 'simplified_texts_to_simplify',
				),
				'options-general.php'
			);

			// collect return values.
			$return['status']                   = 'ok';
			$return['object_id']                = $copy_obj->get_id();
			$return['link']                     = get_permalink( $copy_obj->get_id() );
			$return['language']                 = $languages[ $target_language ]['label'];
			$return['object_type']              = $copy_obj->get_type();
			$return['object_type_name']         = $copy_obj->get_type_name();
			$return['title']                    = $copy_obj->get_title();
			$return['api_title']                = $api_object->get_title();
			$return['edit_link']                = $copy_obj->get_edit_link();
			$return['simplification_list_link'] = $simplification_list_url;
			$return['quota_state']              = $copy_obj->get_quota_state( $api_object );
		}

		// return result.
		wp_send_json( $return );
	}

	/**
	 * Show process of background-simplifications in admin-bar.
	 *
	 * @param WP_Admin_Bar $admin_bar The WP_Admin_Bar-object from WordPress.
	 *
	 * @return void
	 */
	public function show_simplification_process( WP_Admin_Bar $admin_bar ): void {
		// do not show if user has no capabilities for this.
		if ( ! current_user_can( 'edit_el_simplifier' ) ) {
			return;
		}

		// bail if automatic simplifications is disabled.
		if ( 1 !== absint( get_option( 'easy_language_automatic_simplification_enabled', 0 ) ) ) {
			return;
		}

		// get active API.
		$api_obj = Apis::get_instance()->get_active_api();

		// bail if no API is active.
		if ( false === $api_obj ) {
			return;
		}

		// bail if used API has no configuration set.
		if ( false === $api_obj->is_configured() ) {
			return;
		}

		// bail if the quota of the active API is used up, as no simplification could run in background.
		if ( Helper::is_quota_used_up( $api_obj ) ) {
			return;
		}

		// get the counts from cache.
		$counts = get_transient( Db::TRANSIENT_PROCESS_COUNTS );

		// get the counts via DB if they are not cached.
		if ( ! is_array( $counts ) ) {
			$db     = Db::get_instance();
			$counts = array(
				'all'         => $db->count_entries(),
				'simplified'  => $db->count_entries( array( 'has_simplification' => true ) ),
				'to_simplify' => $db->count_entries( $this->get_filter_for_entries_to_simplify() ),
			);

			// cache them for a short time.
			set_transient( Db::TRANSIENT_PROCESS_COUNTS, $counts, MINUTE_IN_SECONDS );
		}

		// get _all_ items.
		$all_entries_count = absint( $counts['all'] );

		// bail if we have no entries at all.
		if ( 0 === $all_entries_count ) {
			return;
		}

		// get already simplified items.
		$simplified_entries_count = absint( $counts['simplified'] );

		// get actual items to process the simplification in background.
		$entries_to_simplify_count = absint( $counts['to_simplify'] );
		$processed                 = ( ( $all_entries_count - $entries_to_simplify_count ) / $all_entries_count ) * 100;

		// get link to list of texts to simplify.
		$url = add_query_arg(
			array(
				'page'   => 'easy_language_settings',
				'tab'    => 'simplified_texts',
				'subtab' => 'simplified_texts_to_simplify',
			),
			admin_url() . 'options-general.php'
		);

		// generate text depending on items to process.
		$admin_bar_text = __( 'Simplifications:', 'easy-language' ) . ' <progress value="' . absint( $processed ) . '" max="100"></progress>';
		/* translators: %1$d and %2$d will be replaced by digits, %3$s will be replaced by the API-title */
		$admin_bar_title = sprintf( __( '%1$d of %2$d texts simplified via %3$s', 'easy-language' ), absint( $simplified_entries_count ), absint( $simplified_entries_count + $entries_to_simplify_count ), esc_html( $api_obj->get_title() ) );

		// hide bar if no simplifications are to run.
		if ( 0 === $entries_to_simplify_count ) {
			return;
		}

		// add not clickable main menu where all languages will be added as dropdown-items.
		$admin_bar->add_menu(
			array(
				'id'     => 'easy-language-simplification-process',
				'parent' => null,
				'group'  => null,
				'title'  => $admin_bar_text,
				'href'   => esc_url( $url ),
				'meta'   => array(
					'title' => $admin_bar_title,
				),
			)
		);
	}

	/**
	 * Save the simplification prevention setting for an object.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function ajax_set_simplification_prevention(): void {
		// check nonce.
		check_ajax_referer( 'easy-language-set-simplification-prevention-nonce', 'nonce' );

		// define return value.
		$return = array(
			'success' => 'ok',
		);

		// get object id.
		$object_id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;

		// get object type.
		$object_type = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : '';

		// bail if capability is not granted.
		if ( ! current_user_can( 'edit_el_simplifier' ) || ! $this->current_user_can_edit_object( $object_id, $object_type ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to edit this object.', 'easy-language' ) ), 403 );
		}

		// is automatic mode prevented?
		$prevent_automatic_mode = isset( $_POST['prevent_automatic_simplification'] ) && 'true' === $_POST['prevent_automatic_simplification'];

		if ( $object_id > 0 && ! empty( $object_type ) ) {
			$post_obj = Helper::get_object( $object_id, $object_type );
			if ( $post_obj instanceof Objects ) {
				$post_obj->set_automatic_mode_prevented( $prevent_automatic_mode );
			}
		}

		// return result.
		wp_send_json( $return );
	}

	/**
	 * Set automatic simplification intervall.
	 *
	 * @param string|null $value The value for the interval.
	 *
	 * @return string
	 */
	public function set_automatic_interval( ?string $value ): string {
		// validate the value.
		$value = Helper::settings_validate_select_field( $value );

		// return empty string if validate is null.
		if ( is_null( $value ) ) {
			return '';
		}

		// reschedule the event only if the interval is registered and differs from the actual one (or no event exists).
		if ( ! empty( $value ) ) {
			$schedules = wp_get_schedules();
			if ( isset( $schedules[ $value ] ) && wp_get_schedule( 'easy_language_automatic_simplification' ) !== $value ) {
				wp_clear_scheduled_hook( 'easy_language_automatic_simplification' );
				wp_schedule_event( time(), $value, 'easy_language_automatic_simplification' );
			}
		}

		// return setting.
		return $value;
	}

	/**
	 * Return array to filter for entries which should be simplified.
	 *
	 * @return array<string,mixed>
	 */
	public function get_filter_for_entries_to_simplify(): array {
		return array(
			'state'            => 'to_simplify',
			'not_prevented'    => true,
			'object_not_state' => 'trash',
		);
	}

	/**
	 * Add custom status-check for running cronjobs of our own plugin.
	 *
	 * @param array<string,mixed> $statuses List of tests to run.
	 * @return array<string,mixed>
	 */
	public function add_site_status_test( array $statuses ): array {
		$statuses['async']['easy_language_automatic_cronjob']        = array(
			'label'    => __( 'Easy Language automatic cronjob', 'easy-language' ),
			'test'     => rest_url( 'easy-language/v1/automatic_cron_checks' ),
			'has_rest' => true,
		);
		$statuses['async']['easy_language_check_for_configured_api'] = array(
			'label'    => __( 'Easy Language API check', 'easy-language' ),
			'test'     => rest_url( 'easy-language/v1/api_check' ),
			'has_rest' => true,
		);
		return $statuses;
	}

	/**
	 * Create automatic simplification cron if it does not exist.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function create_automatic_simplification_cron(): void {
		// check nonce.
		check_admin_referer( 'easy-language-create-schedules', 'nonce' );

		// bail if capability is not granted.
		if ( ! current_user_can( Settings::get_instance()->get_settings_object()->get_capability() ) ) {
			// redirect user.
			wp_safe_redirect( Helper::get_referer_url() );
			exit;
		}

		// check if automatic intervall exist, if not create it.
		if ( ! wp_next_scheduled( 'easy_language_automatic_simplification' ) ) {
			// add it.
			wp_schedule_event( time(), get_option( 'easy_language_automatic_simplification', 'easy_language_15minutly' ), 'easy_language_automatic_simplification' );
		}

		// redirect user back to previous page.
		wp_safe_redirect( Helper::get_referer_url() );
		exit;
	}

	/**
	 * Get post-object by given id.
	 *
	 * @param Objects|false $the_object The object we will return.
	 * @param int           $object_id The object-ID.
	 * @param string        $object_type The requested object type (optional).
	 * @return Objects|false
	 */
	public function get_post_object( Objects|false $the_object, int $object_id, string $object_type = '' ): Objects|false {
		// bail if the object is already found.
		if ( false !== $the_object ) {
			return $the_object;
		}

		// bail if a term is requested: a post with the same ID is not the requested object.
		if ( '' !== $object_type && taxonomy_exists( $object_type ) ) {
			return false;
		}

		// we assume it is a post-object and check for it.
		$wp_post_object = get_post( $object_id );

		// bail if the object could not be found.
		if ( ! $wp_post_object instanceof WP_Post ) {
			return false;
		}

		// check if it is a supported post-type.
		$post_types = self::get_instance()->get_supported_post_types();

		// bail if object is not supported.
		if ( empty( $post_types[ $wp_post_object->post_type ] ) ) {
			return false;
		}

		// return the object.
		return new Post_Object( $object_id );
	}

	/**
	 * Add taxonomies as an additional allowed object type and return the term-object, if requested.
	 *
	 * @param object|false $resulting_object The resulting object.
	 * @param int          $object_id The object-ID.
	 * @param string       $object_type The object-type.
	 * @return object|false
	 */
	public function get_term_object( object|false $resulting_object, int $object_id, string $object_type ): object|false {
		// bail if object is already known.
		if ( false !== $resulting_object ) {
			return $resulting_object;
		}

		// bail if the requested type is not a taxonomy.
		if ( empty( $object_type ) || ! taxonomy_exists( $object_type ) ) {
			return false;
		}

		// get the term in the given taxonomy.
		$term = get_term( $object_id, $object_type );

		// bail if term could not be loaded.
		if ( ! $term instanceof WP_Term ) {
			return false;
		}

		// bail if taxonomy of this term is not supported.
		if ( ! array_key_exists( $term->taxonomy, $this->get_supported_taxonomies() ) ) {
			return false;
		}

		// return our object.
		return new Term_Object( $object_id, $term->taxonomy );
	}

	/**
	 * Change the initial simplify dialog depending on API-configuration.
	 *
	 * @param array<string,array<integer,mixed>> $dialog The dialog-configuration.
	 * @param Api_Base                           $api_obj The API.
	 * @param Post_Object                        $post_object The object used.
	 *
	 * @return array<string,array<integer,mixed>>
	 */
	public function change_first_simplify_dialog( array $dialog, Api_Base $api_obj, Post_Object $post_object ): array {
		// change options if active API is not configured.
		if ( false === $api_obj->is_configured() ) {
			if ( $api_obj->has_settings() && current_user_can( 'manage_options' ) ) {
				/* translators: %1$s will be replaced by the API title, %2$s will be replaced by the object-type-name (e.g. post or page), %3$s will be replaced by the object-title */
				$dialog['texts'][0] = '<p>' . sprintf( __( 'The actual active API %1$s is not yet configured. You can configure it <a href="%2$s">here</a>.<br>Create a simplified %3$s for <i>%4$s</i> to edit is manually.', 'easy-language' ), esc_html( $api_obj->get_title() ), esc_url( $api_obj->get_settings_url() ), esc_html( $post_object->get_type_name() ), esc_html( $post_object->get_title() ) ) . '</p>';
			} else {
				/* translators: %1$s will be replaced by the API title, %2$s will be replaced by the object-type-name (e.g. post or page), %3$s will be replaced by the object-title */
				$dialog['texts'][0] = '<p>' . sprintf( __( 'The actual active API %1$s is not yet configured.<br>Create a simplified %2$s for <i>%3$s</i> to edit is manually.', 'easy-language' ), esc_html( $api_obj->get_title() ), esc_html( $post_object->get_type_name() ), esc_html( $post_object->get_title() ) ) . '</p>';
			}
			$dialog['buttons'][0]            = $dialog['buttons'][1];
			$dialog['buttons'][0]['variant'] = 'primary';
			$dialog['buttons'][1]            = $dialog['buttons'][2];
			unset( $dialog['buttons'][2] );

			// re-index the buttons, so they are a list in JSON (e.g. with an additional settings button).
			$dialog['buttons'] = array_values( $dialog['buttons'] );
		}

		// return resulting dialog.
		return $dialog;
	}

	/**
	 * Delete the requested simplification.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function delete_text_for_simplification(): void {
		// check nonce.
		check_admin_referer( 'easy-language-delete-text-for-simplification', 'nonce' );

		// bail if capability is missing.
		if ( ! current_user_can( Settings::get_instance()->get_settings_object()->get_capability() ) ) {
			// redirect user back to list.
			wp_safe_redirect( Helper::get_referer_url() );
			exit;
		}

		// get requested text.
		$text_id = ! empty( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

		// bail if capability is not granted.
		if ( 0 === $text_id || ! current_user_can( 'edit_el_simplifier' ) ) {
			// redirect user.
			wp_safe_redirect( Helper::get_referer_url() );
			exit;
		}

		// get the text.
		$text_obj = new Text( $text_id );

		// delete the text.
		$text_obj->delete();

		// show success-message.
		$transients_obj = Transients::get_instance();
		$transient_obj  = $transients_obj->add();
		$transient_obj->set_name( 'easy_language_text_deleted' );
		$transient_obj->set_message( '<strong>' . __( 'The chosen text is deleted.', 'easy-language' ) . '</strong>' );
		$transient_obj->set_type( 'success' );
		$transient_obj->save();

		// redirect user back to list.
		wp_safe_redirect( Helper::get_referer_url() );
		exit;
	}

	/**
	 * Delete all to simplified texts.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function delete_all_to_simplified_texts(): void {
		// check nonce.
		check_admin_referer( 'easy-language-delete-all-to-simplified_texts', 'nonce' );

		// bail if capability is not granted.
		if ( ! current_user_can( Settings::get_instance()->get_settings_object()->get_capability() ) ) {
			// redirect user.
			wp_safe_redirect( Helper::get_referer_url() );
			exit;
		}

		// get all texts that should be simplified.
		$entries = Db::get_instance()->get_entries( self::get_instance()->get_filter_for_entries_to_simplify() );

		// delete them.
		foreach ( $entries as $entry ) {
			$entry->delete();
		}

		// show success-message.
		$transients_obj = Transients::get_instance();
		$transient_obj  = $transients_obj->add();
		$transient_obj->set_name( 'easy_language_text_deleted' );
		$transient_obj->set_message( '<strong>' . __( 'All to simplified texts has been deleted.', 'easy-language' ) . '</strong>' );
		$transient_obj->set_type( 'success' );
		$transient_obj->save();

		// Log event.
		Log::get_instance()->add_log( __( 'All to simplify texts has been deleted', 'easy-language' ), 'success' );

		// redirect user back to list.
		wp_safe_redirect( Helper::get_referer_url() );
		exit;
	}

	/**
	 * Check updated translatable term.
	 *
	 * @param int                 $term_id The term-id.
	 * @param int                 $tt_id The term-id.
	 * @param bool                $update Marker whether this is an update (true) or not (false).
	 * @param array<string,mixed> $args List of arguments as array.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function update_translation_of_term( int $term_id, int $tt_id, bool $update, array $args ): void {
		// bail if this is not an update to prevent confusing during creation of simplification-objects.
		if ( ! $update ) {
			return;
		}

		// get the object.
		$term_obj = new Term_Object( $term_id, $args['taxonomy'] );

		// if this is an original object, check its contents.
		if ( $term_obj->is_simplifiable() ) {
			// get the actual texts of the term.
			$description = get_term_field( 'description', $term_id, $args['taxonomy'] );
			$texts       = array(
				'taxonomy_title'       => $term_obj->get_name(),
				'taxonomy_description' => is_string( $description ) ? $description : '',
			);

			// get all simplifications for this object in all active languages.
			foreach ( Languages::get_instance()->get_active_languages() as $language_code => $settings ) {
				$translated_post_id = $term_obj->get_simplification_in_language( $language_code );

				// bail if no simplification exists in this language.
				if ( 0 === $translated_post_id ) {
					continue;
				}

				// loop through the resulting texts and check if the text has been changed (aka: is not available in simplification-db).
				foreach ( $texts as $field => $text ) {
					// bail if the text is empty.
					if ( empty( $text ) ) {
						continue;
					}

					$filter = array(
						'object_id'   => $translated_post_id,
						'object_type' => $term_obj->get_type(),
						'field'       => $field,
						'hash'        => Db::get_instance()->get_string_hash( $text ),
					);
					if ( empty( Db::get_instance()->get_entries( $filter ) ) ) {
						// mark the object as changed as translated content has been changed or new content has been added in the given language.
						$term_obj->mark_as_changed_in_language( $language_code );
					}
				}
			}
		}

		// if this is a simplified object, reset the changed-marker on its original.
		if ( $term_obj->is_simplified() ) {
			$original_post = new Term_Object( $term_obj->get_original_object_as_int(), $args['taxonomy'] );
			// get all simplifications for this object in all active languages.
			foreach ( Languages::get_instance()->get_active_languages() as $language_code => $settings ) {
				$original_post->remove_changed_marker( $language_code );
			}
		}
	}

	/**
	 * Add one column for each enabled language in supported taxonomies.
	 *
	 * @param array<string,string> $columns The columns of this taxonomy-table.
	 *
	 * @return array<string,string>
	 */
	public function add_taxonomy_columns( array $columns ): array {
		// create a new array for columns to get clean ordering.
		$new_columns         = array();
		$new_columns['cb']   = $columns['cb'];
		$new_columns['name'] = $columns['name'];

		// get actual supported languages.
		foreach ( Languages::get_instance()->get_active_languages() as $language_code => $settings ) {
			$new_columns[ 'easy-language ' . strtolower( $language_code ) ] = $settings['label'];
		}

		// return result.
		return array_merge( $new_columns, $columns );
	}

	/**
	 * Add content for the new added columns in taxonomies.
	 *
	 * @param string $default_value The default value for the column.
	 * @param string $column The name of the column.
	 * @param int    $term_id The ID of the term.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_taxonomy_column_content( string $default_value, string $column, int $term_id ): void {
		// get active API for simplification.
		$api_obj = Apis::get_instance()->get_active_api();

		// bail if no API is active.
		if ( ! $api_obj instanceof Api_Base ) {
			return;
		}

		// get term.
		$term = get_term( $term_id );

		// bail if term could not be loaded.
		if ( ! $term instanceof WP_Term ) {
			return;
		}

		// get object of this term.
		$term_object = new Term_Object( $term_id, $term->taxonomy );

		// get actual supported languages.
		foreach ( Languages::get_instance()->get_active_languages() as $language_code => $settings ) {
			if ( 'easy-language ' . strtolower( $language_code ) === $column ) {
				// check if this object is already translated in this language.
				if ( false !== $term_object->is_simplified_in_language( $language_code ) ) {
					// get the term-ID of the translated term.
					$translated_term_id = $term_object->get_simplification_in_language( $language_code );

					// get the page-builder of this object.
					$translated_term_obj = new Term_Object( $translated_term_id, $term->taxonomy );

					// get page-builder-specific edit-link if user has capability for it.
					if ( current_user_can( 'edit_el_simplifier' ) ) {
						$edit_translation = $translated_term_obj->get_edit_link();

						// show link to add simplification for this language.
						/* translators: %1$s is the name of the language */
						echo '<a href="' . esc_url( $edit_translation ) . '" class="dashicons dashicons-edit" title="' . esc_attr( sprintf( __( 'Edit simplification in %1$s', 'easy-language' ), esc_html( $settings['label'] ) ) ) . '">&nbsp;</a>';
					}

					// create link to run simplification of this term via API (if available).
					if ( current_user_can( 'edit_el_simplifier' ) ) {
						// get link to add simplification.
						$do_translation = $translated_term_obj->get_simplification_via_api_link();

						// show link to translate this page via api.
						/* translators: %1$s is the name of the language, %2$s is the name of the used API */
						echo '<a href="' . esc_url( $do_translation ) . '" class="dashicons dashicons-translation easy-language-translate-object" data-id="' . absint( $translated_term_obj->get_id() ) . '" data-link="' . esc_url( (string) get_permalink( $translated_term_obj->get_id() ) ) . '" data-object-type="' . esc_attr( $translated_term_obj->get_type() ) . '" title="' . esc_attr( sprintf( __( 'Simplify this term in %1$s with %2$s.', 'easy-language' ), esc_html( $settings['label'] ), esc_html( $api_obj->get_title() ) ) ) . '">&nbsp;</a>';

						// show quota hint.
						$this->show_quota_hint( $api_obj );
					}

					// get link to delete this simplification if user has capability for it.
					if ( current_user_can( 'delete_el_simplifier' ) ) {
						$delete_translation = $translated_term_obj->get_delete_link();

						// show link to delete the simplified term.
						/* translators: %1$s is the name of the language */
						echo '<a href="' . esc_url( $delete_translation ) . '" class="dashicons dashicons-trash easy-language-trash" title="' . esc_attr( sprintf( __( 'Delete simplification in %1$s', 'easy-language' ), esc_html( $settings['label'] ) ) ) . '" data-object-type-name="' . esc_attr( $translated_term_obj->get_type_name() ) . '" data-title="' . esc_attr( $translated_term_obj->get_title() ) . '">&nbsp;</a>';
					}

					// show mark if content of original page has been changed.
					if ( $term_object->has_changed( $language_code ) && current_user_can( 'edit_el_simplifier' ) ) {
						echo '<span class="dashicons dashicons-image-rotate" title="' . esc_html__( 'Original content has been changed!', 'easy-language' ) . '"></span>';
					}
				} else {
					// create link to simplify this term.
					$create_translation = $term_object->get_simplification_link( $language_code );

					// define dialog for click on simplify-link.
					$dialog = array(
						/* translators: %1$s will be replaced by the object-title */
						'title'   => sprintf( __( 'Add simplification for %1$s', 'easy-language' ), esc_html( $term_object->get_title() ) ),
						'texts'   => array(
							/* translators: %1$s will be replaced by the object-type-name (e.g. post or page), %2$s will be replaced by the API-title */
							'<p>' . sprintf( __( 'Please decide how you want to proceed to simplify this %1$s.<br>Note that the use of the API %2$s may incur costs.', 'easy-language' ), esc_html( $term_object->get_type_name() ), esc_html( $api_obj->get_title() ) ) . '</p>',
						),
						'buttons' => array(
							array(
								'action'  => 'easy_language_add_simplification_object(' . absint( $term_object->get_id() ) . ', "' . $term_object->get_type() . '","' . $language_code . '", "auto", true );',
								'variant' => 'primary',
								/* translators: %1$s will be replaced by the API-title */
								'text'    => sprintf( __( 'Simplify now via %1$s', 'easy-language' ), esc_html( $api_obj->get_title() ) ),
							),
							array(
								'action'  => 'easy_language_add_simplification_object(' . absint( $term_object->get_id() ) . ', "' . $term_object->get_type() . '", "' . $language_code . '", "manually", ' . $api_obj->is_configured() . ' );',
								'variant' => 'secondary',
								/* translators: %1$s will be replaced by the object-type-name (e.g. post or page) */
								'text'    => sprintf( __( 'Just add %1$s', 'easy-language' ), esc_html( $term_object->get_type_name() ) ),
							),
							array(
								'action' => 'closeDialog();',
								'text'   => __( 'Cancel', 'easy-language' ),
							),
						),
					);

					// change options if active API is not configured.
					if ( false === $api_obj->is_configured() ) {
						/* translators: %1$s will be replaced by the object-type-name (e.g. post or page), %2$s will be replaced by the object-title */
						$dialog['texts'][0]              = '<p>' . sprintf( __( 'Create a simplified %1$s for <i>%2$s</i> to edit is manually.', 'easy-language' ), esc_html( $term_object->get_type_name() ), esc_html( $term_object->get_title() ) ) . '</p>';
						$dialog['buttons'][0]            = $dialog['buttons'][1];
						$dialog['buttons'][0]['variant'] = 'primary';
						$dialog['buttons'][1]            = $dialog['buttons'][2];
						unset( $dialog['buttons'][2] );

						// re-index the buttons, so they are a list in JSON.
						$dialog['buttons'] = array_values( $dialog['buttons'] );
					}

					// show link to add simplification for this language.
					/* translators: %1$s is the name of the language */
					echo '<a href="' . esc_url( $create_translation ) . '" class="dashicons dashicons-plus easy-dialog-for-wordpress" data-dialog="' . esc_attr( Helper::get_json( $dialog ) ) . '" title="' . esc_attr( sprintf( __( 'Add translation in %s', 'easy-language' ), $settings['label'] ) ) . '">&nbsp;</a>';
				}
			}
		}
	}

	/**
	 * Add taxonomies as additional allowed object type and return the term-object, if requested.
	 *
	 * @param object|false                              $resulting_object The resulting object.
	 * @param WP_Term|WP_User|WP_Post_Type|WP_Post|null $wp_object The WP Object.
	 * @param int                                       $id The ID of the object.
	 * @return object|false
	 */
	public function get_term_object_by_wp_object( object|false $resulting_object, WP_Term|WP_User|WP_Post_Type|WP_Post|null $wp_object, int $id ): object|false {
		// bail if object is already known.
		if ( false !== $resulting_object ) {
			return $resulting_object;
		}

		// bail if class of object is not "WP_Term".
		if ( ! $wp_object instanceof WP_Term ) {
			return false;
		}

		// we assume it is a term and try to load it via our own objects.
		$term = get_term( $id );

		// bail if term could not be loaded.
		if ( ! $term instanceof WP_Term ) {
			return false;
		}

		// return our own object.
		return new Term_Object( $id, $term->taxonomy );
	}

	/**
	 * Delete the requested simplification.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function delete_simplification(): void {
		// check nonce.
		check_admin_referer( 'easy-language-delete-simplification', 'nonce' );

		// bail if capability is missing.
		if ( ! current_user_can( Settings::get_instance()->get_settings_object()->get_capability() ) ) {
			// redirect user back to list.
			wp_safe_redirect( Helper::get_referer_url() );
			exit;
		}

		// get requested text.
		$text_id = ! empty( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

		// bail if capability is not granted.
		if ( 0 === $text_id || ! current_user_can( 'edit_el_simplifier' ) ) {
			// redirect user.
			wp_safe_redirect( Helper::get_referer_url() );
			exit;
		}

		// get the text object.
		$text_obj = new Text( $text_id );

		// delete the text.
		$text_obj->delete();

		// show success-message.
		$transients_obj = Transients::get_instance();
		$transient_obj  = $transients_obj->add();
		$transient_obj->set_name( 'easy_language_text_deleted' );
		$transient_obj->set_message( '<strong>' . __( 'The chosen text is deleted.', 'easy-language' ) . '</strong>' );
		$transient_obj->set_type( 'success' );
		$transient_obj->save();

		// redirect user back to the list.
		wp_safe_redirect( Helper::get_referer_url() );
		exit;
	}

	/**
	 * Return whether this object is active.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return true;
	}

	/**
	 * Return debug info about a single object via AJAX.
	 *
	 * @return void
	 */
	public function get_debug_info_by_ajax_request(): void {
		// check nonce.
		check_ajax_referer( 'easy-language-get-debug-info', 'nonce' );

		// create the dialog for response.
		$dialog = array(
			'detail' => array(
				'title'   => __( 'Error', 'easy-language' ),
				'texts'   => array(
					'<p><strong>' . __( 'Error loading the debug information.', 'easy-language' ) . '</strong></p>',
				),
				'buttons' => array(
					array(
						'action'  => 'closeDialog();',
						'variant' => 'primary',
						'text'    => __( 'OK', 'easy-language' ),
					),
				),
			),
		);

		// bail if capability is not granted.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json( $dialog );
		}

		// get debug config.
		$config = isset( $_POST['config'] ) && is_array( $_POST['config'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['config'] ) ) : array();

		// bail if no valid config is given.
		if ( empty( $config ) || ! isset( $config['id'], $config['type'] ) ) {
			wp_send_json( $dialog );
		}

		// get the object.
		$object = Helper::get_object( absint( $config['id'] ), $config['type'] );

		// bail if no object could be found.
		if ( ! $object instanceof Objects ) {
			wp_send_json( $dialog );
		}

		// define filter to get all entries for this object.
		$filter = array(
			'object_id'   => $object->get_id(),
			'object_type' => $object->get_type(),
		);

		// get the entries for this object.
		$entries = Db::get_instance()->get_entries( $filter );

		// create the dialog for the response.
		$dialog['detail']['className'] = 'easy-language-debug-info';
		$dialog['detail']['title']     = __( 'Debug information', 'easy-language' );
		$dialog['detail']['texts']     = array(
			'<p><strong>' . __( 'The following contents of this object are simplified:', 'easy-language' ) . '</strong></p>',
		);
		foreach ( $entries as $entry ) {
			// get the original content.
			$original_content = $entry->get_original();

			// bail if content without HTML would be empty.
			if ( empty( wp_strip_all_tags( $original_content ) ) ) {
				continue;
			}

			// add the content to the dialog.
			$dialog['detail']['texts'][] = wp_kses_post( $original_content );
		}

		// return the dialog.
		wp_send_json( $dialog );
	}

	/**
	 * Return whether this is a language plugin.
	 *
	 * @return bool
	 */
	public function is_language_plugin(): bool {
		return true;
	}
}
