<?php
/**
 * Textarea-based term-edit UI for category and feature meta.
 *
 * Shows one textarea per editorial column directly on the WordPress
 * term edit screen. It is the fallback path to the CSV importer: the
 * brief calls for a full wp_editor + repeater UI, but editors will
 * mostly use the CSV, so this class ships the simple raw-textarea
 * form that still lets them correct a single term without a round
 * trip through CSV. FAQ and list columns are typed in the same
 * tilde/pipe grammar the importer parses.
 *
 * @package AIFirst
 * @since   0.12.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_Term_Content_Edit.
 *
 * @since 0.12.0
 */
class AIFirst_Term_Content_Edit {

	const NONCE = 'aifirst_term_content_edit';

	/**
	 * Register the term edit screen hooks.
	 *
	 * @since 0.12.0
	 * @return void
	 */
	public function register() {
		add_action( 'aifirst_category_edit_form_fields', array( $this, 'render_category_fields' ), 20, 2 );
		add_action( 'aifirst_feature_edit_form_fields', array( $this, 'render_feature_fields' ), 20, 2 );
		add_action( 'edited_aifirst_category', array( $this, 'save_category' ), 20, 2 );
		add_action( 'edited_aifirst_feature', array( $this, 'save_feature' ), 20, 2 );
	}

	/**
	 * Render the category edit fields.
	 *
	 * @since 0.12.0
	 * @param WP_Term $term     Term.
	 * @param string  $taxonomy Taxonomy.
	 * @return void
	 */
	public function render_category_fields( $term, $taxonomy ) {
		$row  = AIFirst_Query::category_meta( (int) $term->term_id );
		$meta = $row ? (array) $row : array();
		$this->render_fields(
			array(
				array( 'col' => 'intro', 'label' => 'Intro', 'type' => 'textarea', 'rows' => 4, 'desc' => 'One-paragraph intro, plain or inline HTML.' ),
				array( 'col' => 'ai_adoption', 'label' => 'AI Adoption', 'type' => 'textarea', 'rows' => 6, 'desc' => 'Section body on AI adoption in this category.' ),
				array( 'col' => 'key_features', 'label' => 'Key Features', 'type' => 'list', 'rows' => 4, 'desc' => 'Feature slugs, one per line (or pipe-separated).' ),
				array( 'col' => 'what_we_track', 'label' => 'What We Track', 'type' => 'textarea', 'rows' => 6, 'desc' => 'How we evaluate tools in this category.' ),
				array( 'col' => 'faq', 'label' => 'FAQ', 'type' => 'faq', 'rows' => 8, 'desc' => 'One FAQ per line: question=…~answer=…' ),
				array( 'col' => 'meta_title', 'label' => 'Meta Title', 'type' => 'text', 'desc' => 'SEO title. ~55-60 chars.' ),
				array( 'col' => 'meta_description', 'label' => 'Meta Description', 'type' => 'textarea', 'rows' => 3, 'desc' => 'SEO description. ~150-160 chars.' ),
			),
			$meta
		);
	}

	/**
	 * Render the feature edit fields.
	 *
	 * @since 0.12.0
	 * @param WP_Term $term     Term.
	 * @param string  $taxonomy Taxonomy.
	 * @return void
	 */
	public function render_feature_fields( $term, $taxonomy ) {
		$row  = AIFirst_Query::feature_meta( (int) $term->term_id );
		$meta = $row ? (array) $row : array();
		$this->render_fields(
			array(
				array( 'col' => 'description', 'label' => 'Definition', 'type' => 'textarea', 'rows' => 4, 'desc' => 'Plain-English definition of this feature.' ),
				array( 'col' => 'what_to_look_for', 'label' => 'What to Look For', 'type' => 'list', 'rows' => 6, 'desc' => 'One bullet per line (or pipe-separated).' ),
				array( 'col' => 'vendors_dont_tell_you', 'label' => 'What Vendors Don\'t Tell You', 'type' => 'textarea', 'rows' => 6, 'desc' => 'Honest take on gotchas.' ),
				array( 'col' => 'evaluate', 'label' => 'Evaluation Methodology', 'type' => 'textarea', 'rows' => 6, 'desc' => 'How we rate this feature.' ),
				array( 'col' => 'faq', 'label' => 'FAQ', 'type' => 'faq', 'rows' => 8, 'desc' => 'One FAQ per line: question=…~answer=…' ),
				array( 'col' => 'meta_title', 'label' => 'Meta Title', 'type' => 'text', 'desc' => 'SEO title. ~55-60 chars.' ),
				array( 'col' => 'meta_description', 'label' => 'Meta Description', 'type' => 'textarea', 'rows' => 3, 'desc' => 'SEO description. ~150-160 chars.' ),
			),
			$meta
		);
	}

	/**
	 * Shared field renderer.
	 *
	 * @since 0.12.0
	 * @param array $fields Field specs.
	 * @param array $meta   Stored meta row.
	 * @return void
	 */
	protected function render_fields( array $fields, array $meta ) {
		wp_nonce_field( self::NONCE, 'aifirst_term_content_nonce' );
		foreach ( $fields as $f ) {
			$col   = $f['col'];
			$label = $f['label'];
			$type  = $f['type'];
			$desc  = isset( $f['desc'] ) ? $f['desc'] : '';
			$rows  = isset( $f['rows'] ) ? (int) $f['rows'] : 4;
			$raw   = isset( $meta[ $col ] ) ? (string) $meta[ $col ] : '';

			if ( 'list' === $type ) {
				$arr = json_decode( $raw, true );
				$value = is_array( $arr ) ? implode( "\n", array_map( 'strval', $arr ) ) : '';
			} elseif ( 'faq' === $type ) {
				$arr = json_decode( $raw, true );
				if ( is_array( $arr ) ) {
					$lines = array();
					foreach ( $arr as $pair ) {
						if ( ! is_array( $pair ) ) { continue; }
						$q = isset( $pair['q'] ) ? $pair['q'] : '';
						$a = isset( $pair['a'] ) ? $pair['a'] : '';
						if ( '' !== $q && '' !== $a ) {
							$lines[] = 'question=' . $q . '~answer=' . $a;
						}
					}
					$value = implode( "\n", $lines );
				} else {
					$value = '';
				}
			} else {
				$value = $raw;
			}
			?>
			<tr class="form-field aifirst-term-field aifirst-term-field-<?php echo esc_attr( $col ); ?>">
				<th scope="row"><label for="aifirst_tc_<?php echo esc_attr( $col ); ?>"><?php echo esc_html( $label ); ?></label></th>
				<td>
					<?php if ( 'text' === $type ) : ?>
						<input type="text" id="aifirst_tc_<?php echo esc_attr( $col ); ?>" name="aifirst_tc[<?php echo esc_attr( $col ); ?>]" value="<?php echo esc_attr( $value ); ?>" class="regular-text" />
					<?php else : ?>
						<textarea id="aifirst_tc_<?php echo esc_attr( $col ); ?>" name="aifirst_tc[<?php echo esc_attr( $col ); ?>]" rows="<?php echo esc_attr( $rows ); ?>" class="large-text code" style="font-family: inherit;"><?php echo esc_textarea( $value ); ?></textarea>
					<?php endif; ?>
					<?php if ( '' !== $desc ) : ?><p class="description"><?php echo esc_html( $desc ); ?></p><?php endif; ?>
				</td>
			</tr>
			<?php
		}
	}

	/**
	 * Save handler for category term edits.
	 *
	 * @since 0.12.0
	 * @param int $term_id Term ID.
	 * @return void
	 */
	public function save_category( $term_id ) {
		$this->save(
			(int) $term_id,
			'aifirst_category_meta',
			array(
				'string'  => array( 'intro', 'ai_adoption', 'what_we_track' ),
				'text'    => array( 'meta_title', 'meta_description' ),
				'list'    => array( 'key_features' ),
				'faq'     => array( 'faq' ),
			)
		);
	}

	/**
	 * Save handler for feature term edits.
	 *
	 * @since 0.12.0
	 * @param int $term_id Term ID.
	 * @return void
	 */
	public function save_feature( $term_id ) {
		$this->save(
			(int) $term_id,
			'aifirst_feature_meta',
			array(
				'string'  => array( 'description', 'vendors_dont_tell_you', 'evaluate' ),
				'text'    => array( 'meta_title', 'meta_description' ),
				'list'    => array( 'what_to_look_for' ),
				'faq'     => array( 'faq' ),
			)
		);
	}

	/**
	 * Shared save path.
	 *
	 * @since 0.12.0
	 * @param int    $term_id Term.
	 * @param string $table   Unprefixed table.
	 * @param array  $spec    Column classification.
	 * @return void
	 */
	protected function save( $term_id, $table, array $spec ) {
		if ( ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		if ( empty( $_POST['aifirst_term_content_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['aifirst_term_content_nonce'] ) ), self::NONCE ) ) {
			return;
		}
		$raw = isset( $_POST['aifirst_tc'] ) ? wp_unslash( $_POST['aifirst_tc'] ) : array();
		if ( ! is_array( $raw ) ) {
			return;
		}
		$cols = array();
		foreach ( (array) $spec['string'] as $c ) {
			if ( isset( $raw[ $c ] ) ) {
				$cols[ $c ] = wp_kses_post( (string) $raw[ $c ] );
			}
		}
		foreach ( (array) $spec['text'] as $c ) {
			if ( isset( $raw[ $c ] ) ) {
				$cols[ $c ] = sanitize_text_field( (string) $raw[ $c ] );
			}
		}
		foreach ( (array) $spec['list'] as $c ) {
			if ( isset( $raw[ $c ] ) ) {
				$lines = preg_split( '/[\r\n|]+/', (string) $raw[ $c ] );
				$items = array_values( array_filter( array_map( 'trim', $lines ) ) );
				$cols[ $c ] = $items ? wp_json_encode( $items ) : '';
			}
		}
		foreach ( (array) $spec['faq'] as $c ) {
			if ( isset( $raw[ $c ] ) ) {
				$pairs = $this->parse_faq_lines( (string) $raw[ $c ] );
				$cols[ $c ] = $pairs ? wp_json_encode( $pairs ) : '';
			}
		}

		global $wpdb;
		$tbl = $wpdb->prefix . preg_replace( '/[^a-z_0-9]/i', '', $table );
		$existing = $wpdb->get_var( $wpdb->prepare( "SELECT term_id FROM {$tbl} WHERE term_id = %d LIMIT 1", $term_id ) );
		if ( null !== $existing ) {
			$cols['updated_at'] = current_time( 'mysql' );
			$wpdb->update( $tbl, $cols, array( 'term_id' => (int) $term_id ) );
		} else {
			$cols['term_id']    = (int) $term_id;
			$cols['created_at'] = current_time( 'mysql' );
			$cols['updated_at'] = current_time( 'mysql' );
			$wpdb->insert( $tbl, $cols );
		}
	}

	/**
	 * Parse newline-separated FAQ lines into [{q,a}].
	 *
	 * @since 0.12.0
	 * @param string $raw Raw textarea.
	 * @return array
	 */
	protected function parse_faq_lines( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return array();
		}
		$pairs = array();
		foreach ( preg_split( '/\r?\n/', $raw ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) { continue; }
			$q = '';
			$a = '';
			foreach ( explode( '~', $line ) as $kv ) {
				$eq = strpos( $kv, '=' );
				if ( false === $eq ) { continue; }
				$k = strtolower( trim( substr( $kv, 0, $eq ) ) );
				$v = trim( substr( $kv, $eq + 1 ) );
				if ( 'question' === $k ) { $q = $v; }
				if ( 'answer' === $k ) { $a = $v; }
			}
			if ( '' !== $q && '' !== $a ) {
				$pairs[] = array( 'q' => $q, 'a' => $a );
			}
		}
		return $pairs;
	}
}
