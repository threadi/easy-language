<?php
/**
 * File for parsing Elementor pagebuilder for simplifications.
 *
 * @package easy-language
 */

namespace easyLanguage\Parser;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyLanguage\EasyLanguage\Objects;
use Elementor\Core\Base\Document;
use Elementor\Core\Files\CSS\Post as Post_CSS;
use Elementor\Plugin;
use easyLanguage\EasyLanguage\Parser;
use easyLanguage\EasyLanguage\Parser_Base;
use easyLanguage\EasyLanguage\Post_Object;

/**
 * Handler for parsing Elementor-widgets.
 */
class Elementor extends Parser_Base implements Parser {
	/**
	 * The internal name of this parser.
	 *
	 * @var string
	 */
	protected string $name = 'Elementor';

	/**
	 * Instance of this object.
	 *
	 * @var ?Elementor
	 */
	private static ?Elementor $instance = null;

	/**
	 * Constructor for this object.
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
	public static function get_instance(): Elementor {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Define flow-text-widgets.
	 *
	 * @return array
	 */
	private function get_flow_text_widgets(): array {
		$widgets = array(
			'text-editor'          => array(
				'editor',
			),
			'heading'              => array(
				'title',
			),
			'testimonial-carousel' => array(
				'slides' => array(
					'content',
				),
			),
			'icon-list'            => array(
				'icon_list' => array(
					'text',
				),
			),
			'button'               => array(
				'text',
			),
		);

		/**
		 * Filter the possible Elementor widgets.
		 *
		 * @since 2.0.0 Available since 2.0.0.
		 *
		 * @param array $widgets List of widgets.
		 */
		return apply_filters( 'easy_language_elementor_text_widgets', $widgets );
	}

	/**
	 * Return whether a given widget used HTML or not for its texts.
	 *
	 * @param string $widget_name The requested widget.
	 *
	 * @return bool
	 */
	private function is_flow_text_widget_html( string $widget_name ): bool {
		$html_support_widgets = array(
			'text-editor' => true,
		);

		/**
		 * Filter the possible Elementor widgets with HTML-support.
		 *
		 * @since 2.0.0 Available since 2.0.0.
		 *
		 * @param array $html_support_widgets List of widgets with HTML-support.
		 */
		$html_widgets = apply_filters( 'easy_language_elementor_html_widgets', $html_support_widgets );

		return ! empty( $html_widgets[ $widget_name ] );
	}

	/**
	 * Return parsed texts.
	 *
	 * Get the elementor-content and parse its widgets to get the content of flow-text-widgets.
	 *
	 * @return array<array<string,mixed>>
	 */
	public function get_parsed_texts(): array {
		// do nothing if Elementor is not active.
		if ( false === $this->is_elementor_active() ) {
			return array();
		}

		// define returning list.
		$resulting_texts = array();

		// get the Elementor document.
		$document = $this->get_document();

		// bail if document could not be loaded.
		if ( ! $document instanceof Document ) {
			return array();
		}

		// get the actual elementor_data to get the texts of supported widgets.
		$data = $document->get_elements_data();
		if ( ! empty( $data ) ) {
			foreach ( $data as $container ) {
				if ( ! empty( $container['elements'] ) && is_array( $container['elements'] ) ) {
					foreach ( $container['elements'] as $widget ) {
						$resulting_texts = $this->get_widgets( (array) $widget, $resulting_texts );
					}
				}
			}
		}

		// return resulting texts.
		return $resulting_texts;
	}

	/**
	 * Replace single original text with translation.
	 *
	 * We replace the text complete 1:1.
	 *
	 * @param string $original_complete The original text.
	 * @param string $simplified_part The simplified text-part.
	 * @return string
	 */
	public function get_text_with_simplifications( string $original_complete, string $simplified_part ): string {
		// do nothing if Elementor is not active.
		if ( false === $this->is_elementor_active() ) {
			return $original_complete;
		}

		// get the Elementor document.
		$document = $this->get_document();

		// bail if document could not be loaded.
		if ( ! $document instanceof Document ) {
			return $original_complete;
		}

		// replace content in postmeta "_elementor_data".
		$data = $document->get_elements_data();
		if ( ! empty( $data ) ) {
			foreach ( $data as $index1 => $container ) {
				if ( ! empty( $container['elements'] ) && is_array( $container['elements'] ) ) {
					foreach ( $container['elements'] as $index2 => $widget ) {
						// bail if widget is not an array.
						if ( ! is_array( $widget ) ) {
							continue;
						}

						$data[ $index1 ]['elements'][ $index2 ] = $this->replace_content_in_widgets( $widget, $simplified_part );
					}
				}
			}

			// get the resulting JSON.
			$json = wp_json_encode( $data );

			// save it, if the JSON could be created.
			if ( is_string( $json ) ) {
				update_post_meta( $this->get_object_id(), '_elementor_data', wp_slash( $json ) );
			}
		}

		// replacement for post_content.
		return str_replace( $this->get_text(), $simplified_part, $original_complete );
	}

	/**
	 * Loop through the elementor-widget to get the contents of the defined
	 * flow-text-widgets.
	 *
	 * @param array $widget The widget-array.
	 * @param array $resulting_texts The resulting texts as array.
	 * @return array
	 */
	private function get_widgets( array $widget, array $resulting_texts ): array {
		// get content if it is a valid flow-text-widget.
		$flow_text_widgets = $this->get_flow_text_widgets();
		if ( ! empty( $widget['widgetType'] ) && ! empty( $flow_text_widgets[ $widget['widgetType'] ] ) ) {
			foreach ( $flow_text_widgets[ $widget['widgetType'] ] as $name => $text ) {
				if ( is_array( $text ) ) {
					// bail if the setting is not a list.
					if ( empty( $widget['settings'][ $name ] ) || ! is_array( $widget['settings'][ $name ] ) ) {
						continue;
					}

					foreach ( $widget['settings'][ $name ] as $index => $content ) {
						foreach ( $text as $content_key ) {
							if ( ! empty( $widget['settings'][ $name ][ $index ][ $content_key ] ) ) {
								$resulting_texts[] = array(
									'text' => $widget['settings'][ $name ][ $index ][ $content_key ],
									'html' => $this->is_flow_text_widget_html( $widget['widgetType'] ),
								);
							}
						}
					}
				} elseif ( ! empty( $widget['settings'][ $text ] ) ) {
						$resulting_texts[] = array(
							'text' => $widget['settings'][ $text ],
							'html' => $this->is_flow_text_widget_html( $widget['widgetType'] ),
						);
				}
			}
		}

		// bail if no inner-widgets are present.
		if ( empty( $widget['elements'] ) || ! is_array( $widget['elements'] ) ) {
			return $resulting_texts;
		}

		// loop through inner-widgets.
		foreach ( $widget['elements'] as $sub_widget ) {
			// bail if the sub widget is not an array.
			if ( ! is_array( $sub_widget ) ) {
				continue;
			}

			$resulting_texts = $this->get_widgets( $sub_widget, $resulting_texts );
		}

		// return the resulting list.
		return $resulting_texts;
	}

	/**
	 * Replace the original widget texts with the translated texts.
	 * Only in the supported flow-text-elements.
	 *
	 * @param array  $widget The widget-array.
	 * @param string $simplified_text The simplified text-part.
	 * @return array
	 */
	private function replace_content_in_widgets( array $widget, string $simplified_text ): array {
		// get content if it is a valid flow-text-widget.
		$flow_text_widgets = $this->get_flow_text_widgets();
		if ( ! empty( $widget['widgetType'] ) && ! empty( $flow_text_widgets[ $widget['widgetType'] ] ) ) {
			foreach ( $flow_text_widgets[ $widget['widgetType'] ] as $name => $text ) {
				if ( is_array( $text ) ) {
					// bail if the setting is not a list.
					if ( empty( $widget['settings'][ $name ] ) || ! is_array( $widget['settings'][ $name ] ) ) {
						continue;
					}

					foreach ( $widget['settings'][ $name ] as $index => $content ) {
						foreach ( $text as $content_key ) {
							if ( isset( $widget['settings'][ $name ][ $index ][ $content_key ] ) && $this->get_text() === $widget['settings'][ $name ][ $index ][ $content_key ] ) {
								$widget['settings'][ $name ][ $index ][ $content_key ] = $simplified_text;
							}
						}
					}
				} elseif ( isset( $widget['settings'][ $text ] ) && $this->get_text() === $widget['settings'][ $text ] ) {
						$widget['settings'][ $text ] = $simplified_text;
				}
			}
		}

		// bail if no inner-widgets are present.
		if ( empty( $widget['elements'] ) || ! is_array( $widget['elements'] ) ) {
			return $widget;
		}

		// loop through inner-widgets.
		foreach ( $widget['elements'] as $index => $sub_widget ) {
			// bail if the sub widget is not an array.
			if ( ! is_array( $sub_widget ) ) {
				continue;
			}

			$widget['elements'][ $index ] = $this->replace_content_in_widgets( $sub_widget, $simplified_text );
		}

		// return resulting widget.
		return $widget;
	}

	/**
	 * Return whether the plugin Elementor is active.
	 *
	 * @return bool
	 */
	private function is_elementor_active(): bool {
		return \easyLanguage\PageBuilder\Elementor::get_instance()->is_active();
	}

	/**
	 * Return whether the given object is using this page builder.
	 *
	 * @param Post_Object $post_object The post-object to check.
	 *
	 * @return bool
	 */
	public function is_object_using_pagebuilder( Post_Object $post_object ): bool {
		return ! empty( get_post_meta( $post_object->get_id(), '_elementor_data', true ) );
	}

	/**
	 * Return edit link for elementor-object.
	 *
	 * @return string
	 */
	public function get_edit_link(): string {
		// get the Elementor document.
		$document = $this->get_document();

		// bail if document could not be loaded.
		if ( ! $document instanceof Document ) {
			return parent::get_edit_link();
		}

		return $document->get_edit_url();
	}

	/**
	 * Return the Elementor document of the actual object.
	 *
	 * @return Document|null
	 */
	private function get_document(): ?Document {
		// bail if Elementor is not active.
		if ( ! $this->is_elementor_active() || ! class_exists( Plugin::class ) || ! class_exists( Document::class ) ) {
			return null;
		}

		// get the document.
		$document = Plugin::$instance->documents->get( $this->get_object_id() );

		// bail if document could not be loaded.
		if ( ! $document instanceof Document ) {
			return null;
		}

		// return the document.
		return $document;
	}

	/**
	 * Return whether this parser is active.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return $this->is_elementor_active();
	}

	/**
	 * Run Elementor-specific updates on object.
	 *
	 * @param Objects $post_object The object.
	 *
	 * @return void
	 */
	public function update_object( Objects $post_object ): void {
		// get the object ID.
		$object_id = $post_object->get_id();

		// bail if no ID is given.
		if ( $object_id <= 0 ) {
			return;
		}

		// remove the element cache of Elementor so the changed texts are used in the frontend.
		delete_post_meta( $object_id, '_elementor_element_cache' );

		// bail if the Elementor CSS class is not available.
		if ( ! class_exists( Post_CSS::class ) ) {
			return;
		}

		// update object-specific css.
		$post_css = Post_CSS::create( $object_id );
		$post_css->update();
	}
}
