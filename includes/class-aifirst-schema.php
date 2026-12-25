<?php
/**
 * Schema.org JSON-LD emitter.
 *
 * Builds structured data per template and emits it in wp_head priority 20.
 * Every builder reads real stored data; empty fields are omitted, not
 * emitted as empty strings.
 *
 * @package AIFirst
 * @since   0.7.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_Schema.
 *
 * @since 0.7.0
 */
class AIFirst_Schema {

	/**
	 * Hook emission.
	 *
	 * Normally emits on wp_head priority 20. When Rank Math is active
	 * it hooks the rank_math/json_ld filter instead so its blocks are
	 * merged into Rank Math's own JSON-LD payload — Rank Math replaces
	 * every other JSON-LD block on the page otherwise.
	 *
	 * @since 0.7.0
	 * @return void
	 */
	public function register() {
		add_action( 'wp_head', array( $this, 'maybe_emit_schema' ), 20 );
		// @since 0.11.0 — Rank Math merge path. Priority 99 so our
		// blocks are added AFTER Rank Math has assembled its own data
		// array, just before it is serialized.
		add_filter( 'rank_math/json_ld', array( $this, 'merge_into_rank_math' ), 99, 2 );
		// @since 0.13.0 — Rank Math prints JSON-LD on rank_math/head at 90 and
		// runs it through wp_kses_post last, which turns every "&" into
		// "&amp;". No filter runs after that, so correct the printed block.
		add_action( 'rank_math/head', array( $this, 'start_json_ld_buffer' ), 89 );
		add_action( 'rank_math/head', array( $this, 'end_json_ld_buffer' ), 91 );
		// @since 0.11.1 — fallback emit: if Rank Math is active but its
		// JSON-LD module is disabled (or the filter otherwise never
		// fires), wp_footer runs late enough to still land valid
		// structured data on the page.
		add_action( 'wp_footer', array( $this, 'maybe_emit_fallback' ), 5 );
	}

	/**
	 * Start capturing Rank Math's JSON-LD block.
	 *
	 * @since 0.13.0
	 * @return void
	 */
	public function start_json_ld_buffer() {
		ob_start();
	}

	/**
	 * Print the captured block with plain ampersands. JSON-LD is not HTML,
	 * so parsers read "&amp;" literally.
	 *
	 * @since 0.13.0
	 * @return void
	 */
	public function end_json_ld_buffer() {
		echo str_replace( '&amp;', '&', (string) ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput -- Rank Math already sanitized it.
	}

	/**
	 * True when Rank Math is active on this install.
	 *
	 * @since 0.11.0
	 * @return bool
	 */
	protected function is_rank_math_active() {
		return class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' );
	}

	/**
	 * Track whether the rank_math/json_ld filter actually fired.
	 *
	 * @since 0.11.1
	 * @var bool
	 */
	protected $merge_fired = false;

	/**
	 * Build every schema block for the current request.
	 *
	 * Factored out of maybe_emit_schema() so both the wp_head emitter
	 * and the rank_math/json_ld filter path can share one builder.
	 *
	 * @since 0.11.0
	 * @return array[] List of JSON-LD block arrays.
	 */
	protected function build_blocks_for_current_request() {
		$blocks = array();

		// @since 0.9.0 — Rank Math (or any other SEO plugin) can opt
		// out of each schema type. Default: plugin emits.
		$emit_tool = (bool) apply_filters( 'aifirst_schema_emit_softwareapplication', true );

		if ( is_singular( 'aifirst_tool' ) ) {
			if ( $emit_tool ) {
				$blocks[] = $this->build_tool_schema( get_post() );
			}
			$blocks[] = $this->build_breadcrumbs_schema( $this->breadcrumbs_for_tool( get_post() ) );
			$blocks[] = $this->build_faq_for_tool( get_post() );
		} elseif ( is_singular( 'aifirst_comparison' ) ) {
			$blocks[] = $this->build_comparison_schema( get_post() );
			$blocks[] = $this->build_breadcrumbs_schema(
				array(
					array( 'name' => __( 'Home', 'aifirstsaas' ), 'url' => home_url( '/' ) ),
					array( 'name' => __( 'Compare', 'aifirstsaas' ), 'url' => home_url( '/compare/' ) ),
					array( 'name' => get_the_title( get_post() ), 'url' => get_permalink( get_post() ) ),
				)
			);
		} elseif ( is_tax( 'aifirst_category' ) ) {
			$term     = get_queried_object();
			$blocks[] = $this->build_tax_schema( $term, 'aifirst_category' );
			$blocks[] = $this->build_breadcrumbs_schema(
				array(
					array( 'name' => __( 'Home', 'aifirstsaas' ), 'url' => home_url( '/' ) ),
					array( 'name' => __( 'Categories', 'aifirstsaas' ), 'url' => home_url( '/categories/' ) ),
					array( 'name' => $term ? $term->name : '', 'url' => $term ? get_term_link( $term ) : '' ),
				)
			);
			if ( $term ) {
				$blocks[] = $this->build_faq_block( $this->faq_rows_for_term( $term, 'aifirst_category' ) );
			}
		} elseif ( is_tax( 'aifirst_feature' ) ) {
			$term     = get_queried_object();
			$blocks[] = $this->build_tax_schema( $term, 'aifirst_feature' );
			$blocks[] = $this->build_breadcrumbs_schema(
				array(
					array( 'name' => __( 'Home', 'aifirstsaas' ), 'url' => home_url( '/' ) ),
					array( 'name' => __( 'AI Features', 'aifirstsaas' ), 'url' => home_url( '/ai-features/' ) ),
					array( 'name' => $term ? $term->name : '', 'url' => $term ? get_term_link( $term ) : '' ),
				)
			);
			if ( $term ) {
				$blocks[] = $this->build_faq_block( $this->faq_rows_for_term( $term, 'aifirst_feature' ) );
			}
		} elseif ( is_post_type_archive( 'aifirst_tool' ) ) {
			$blocks[] = $this->build_tools_archive_schema();
			$blocks[] = $this->build_breadcrumbs_schema(
				array(
					array( 'name' => __( 'Home', 'aifirstsaas' ), 'url' => home_url( '/' ) ),
					array( 'name' => __( 'All Tools', 'aifirstsaas' ), 'url' => get_post_type_archive_link( 'aifirst_tool' ) ),
				)
			);
			$blocks[] = $this->build_faq_block( AIFirst_Query::faq() );
		} elseif ( is_singular( 'post' ) ) {
			$blocks[] = $this->build_post_schema( get_post() );
		}

		// @since 0.9.0 — BreadcrumbList on plugin-owned virtual pages.
		$qv_page = (string) get_query_var( AIFirst_Public::QV_PAGE, '' );
		if ( '' !== $qv_page ) {
			$crumbs = $this->breadcrumbs_for_qv_page( $qv_page );
			if ( ! empty( $crumbs ) ) {
				$blocks[] = $this->build_breadcrumbs_schema( $crumbs );
			}
		}

		// Prune empties.
		return array_values( array_filter( $blocks ) );
	}

	/**
	 * Decide what to emit for the current request (wp_head path).
	 *
	 * Skipped when Rank Math is active — the rank_math/json_ld filter
	 * path below merges blocks into Rank Math's single payload instead.
	 *
	 * @since 0.7.0
	 * @return void
	 */
	public function maybe_emit_schema() {
		if ( $this->is_rank_math_active() ) {
			return;
		}
		foreach ( $this->build_blocks_for_current_request() as $b ) {
			$this->emit( $b );
		}
	}

	/**
	 * Merge plugin blocks into Rank Math's JSON-LD payload.
	 *
	 * Rank Math emits exactly one <script type="application/ld+json">
	 * per request and replaces every other JSON-LD tag it finds, so
	 * our blocks have to arrive through its own filter to appear.
	 *
	 * @since 0.11.0
	 * @param array  $data    RM's JSON-LD blocks (keyed array).
	 * @param object $jsonld  RM's JsonLD instance (unused).
	 * @return array
	 */
	public function merge_into_rank_math( $data, $jsonld = null ) {
		unset( $jsonld );
		$this->merge_fired = true;
		if ( ! is_array( $data ) ) {
			$data = array();
		}

		// @since 0.11.4 — Rank Math emits its own CollectionPage on
		// taxonomy archives. If we add another CollectionPage block
		// of our own, Google sees two @type: CollectionPage entries
		// at the same URL. Instead, when our builder returns one,
		// merge its ItemList into the existing RM entry and skip
		// adding the duplicate.
		$i = 0;
		foreach ( $this->build_blocks_for_current_request() as $block ) {
			// @since 0.11.4 — decode HTML entities before merging so
			// Rank Math's serializer, which also calls wp_json_encode,
			// doesn't carry "&amp;" into the final <script> output.
			$block = $this->decode_entities_deep( $block );
			$type  = isset( $block['@type'] ) ? (string) $block['@type'] : 'Thing';

			if ( 'CollectionPage' === $type ) {
				$existing_key = $this->find_existing_type_key( $data, 'CollectionPage' );
				if ( null !== $existing_key ) {
					if ( isset( $block['mainEntity'] ) ) {
						// Only overwrite mainEntity when RM's entry
						// does not already carry one, otherwise append
						// to an itemListElement array if ours would be
						// bigger. RM usually ships CollectionPage
						// without mainEntity, so this is the common
						// path.
						if ( empty( $data[ $existing_key ]['mainEntity'] ) ) {
							$data[ $existing_key ]['mainEntity'] = $block['mainEntity'];
						} elseif (
							is_array( $data[ $existing_key ]['mainEntity'] ) &&
							isset( $data[ $existing_key ]['mainEntity']['itemListElement'] ) &&
							is_array( $data[ $existing_key ]['mainEntity']['itemListElement'] )
						) {
							// RM already has an ItemList — leave it;
							// ours is derivative of the same tools.
						} else {
							$data[ $existing_key ]['mainEntity'] = $block['mainEntity'];
						}
					}
					if ( isset( $block['description'] ) && empty( $data[ $existing_key ]['description'] ) ) {
						$data[ $existing_key ]['description'] = $block['description'];
					}
					++$i;
					continue;
				}
			}

			$key = 'aifirst_' . strtolower( $type ) . '_' . ( $i++ );
			$data[ $key ] = $block;
		}

		// @since 0.13.0 — on a virtual page Rank Math describes the blog
		// index. Point its CollectionPage at the page being viewed.
		$hub = AIFirst_SEO::hub_canonical();
		$key = '' !== $hub ? $this->find_existing_type_key( $data, 'CollectionPage' ) : null;
		if ( null !== $key ) {
			$data[ $key ]['@id']  = $hub . '#webpage';
			$data[ $key ]['url']  = $hub;
			$data[ $key ]['name'] = wp_get_document_title();
		}

		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( '[AIFirst_Schema] rank_math/json_ld merged ' . $i . ' block(s) for ' . ( function_exists( 'get_queried_object_id' ) ? (string) get_queried_object_id() : 'unknown' ) );
		}
		return $data;
	}

	/**
	 * Find the key of the first entry in a Rank Math json_ld data array
	 * whose @type matches the given type (case-sensitive).
	 *
	 * @since 0.11.4
	 * @param array  $data JSON-LD block map.
	 * @param string $type Schema type to look for.
	 * @return string|int|null
	 */
	protected function find_existing_type_key( array $data, $type ) {
		foreach ( $data as $key => $entry ) {
			if ( is_array( $entry ) && isset( $entry['@type'] ) && $entry['@type'] === $type ) {
				return $key;
			}
		}
		return null;
	}

	/**
	 * Fallback emitter: runs on wp_footer priority 5 when Rank Math is
	 * active but its JSON-LD filter never fired for this request (its
	 * schema module may be off, or the page type is not handled by RM).
	 *
	 * @since 0.11.1
	 * @return void
	 */
	public function maybe_emit_fallback() {
		if ( ! $this->is_rank_math_active() ) {
			return;
		}
		if ( $this->merge_fired ) {
			return;
		}
		foreach ( $this->build_blocks_for_current_request() as $b ) {
			$this->emit( $b );
		}
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( '[AIFirst_Schema] rank_math/json_ld did not fire; emitted blocks on wp_footer instead.' );
		}
	}

	/**
	 * Build SoftwareApplication schema for a tool.
	 *
	 * @since 0.7.0
	 * @param WP_Post $post Tool post.
	 * @return array|null
	 */
	public function build_tool_schema( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return null;
		}
		$meta = AIFirst_Query::tool_meta( $post->ID );
		if ( ! $meta ) {
			return null;
		}
		$tool_id = (string) $meta->tool_id;

		$schema = array(
			'@context' => 'https://schema.org',
			'@type'    => 'SoftwareApplication',
			'name'     => get_the_title( $post ),
			'url'      => get_permalink( $post ),
		);

		$desc = (string) ( get_the_excerpt( $post ) ?: wp_strip_all_tags( $post->post_content ) );
		if ( '' !== $desc ) {
			$schema['description'] = wp_strip_all_tags( $desc );
		}

		$cats = get_the_terms( $post->ID, 'aifirst_category' );
		if ( $cats && ! is_wp_error( $cats ) ) {
			$schema['applicationCategory'] = $cats[0]->name;
		}
		$schema['operatingSystem'] = 'Web';

		// @since 0.11.0 — screenshot_url is the tool's interface
		// screenshot (preferred for SoftwareApplication). When present,
		// emit it as both `image` (default picture for the entity) and
		// `screenshot` (the SoftwareApplication-specific property).
		$screenshot = isset( $meta->screenshot_url ) ? (string) $meta->screenshot_url : '';
		if ( '' !== $screenshot ) {
			$schema['image']      = $screenshot;
			$schema['screenshot'] = $screenshot;
		} elseif ( has_post_thumbnail( $post ) ) {
			$img = wp_get_attachment_image_url( get_post_thumbnail_id( $post ), 'full' );
			if ( $img ) {
				$schema['image'] = $img;
			}
		} elseif ( '' !== (string) $meta->logo_url ) {
			$schema['image'] = (string) $meta->logo_url;
		}

		// Offers — one per plan.
		//
		// @since 0.11.4 — plan rows with no stored monthly price AND
		// is_free=0 are custom-pricing (Enterprise, Contact Us). We
		// used to silently emit price=0 for them, which misleads
		// Google. Now:
		//   price_usd_monthly > 0           → emit price + USD
		//   price_usd_monthly == 0 AND free → emit price=0 + USD
		//   null / unknown price, not free  → omit price entirely
		//                                     and add description
		//                                     so the Offer is still
		//                                     well-formed.
		$plans  = AIFirst_Query::plans( $tool_id );
		$offers = array();
		foreach ( (array) $plans as $p ) {
			if ( '' === (string) $p->plan_name ) {
				continue;
			}
			$offer = array(
				'@type' => 'Offer',
				'name'  => (string) $p->plan_name,
			);

			$price   = $p->price_usd_monthly;
			$is_free = 1 === (int) $p->is_free;

			if ( null !== $price && (float) $price > 0 ) {
				$offer['price']         = (string) $price;
				$offer['priceCurrency'] = 'USD';
			} elseif ( $is_free ) {
				$offer['price']         = '0';
				$offer['priceCurrency'] = 'USD';
			} else {
				// Custom-pricing plan: price is unknown, not zero.
				// Omit price; use priceSpecification + description so
				// consumers still see a priced-offering shape.
				$offer['priceSpecification'] = array(
					'@type'         => 'PriceSpecification',
					'priceCurrency' => 'USD',
				);
				$offer['description'] = __( 'Custom pricing', 'aifirstsaas' );
			}

			$offers[] = $offer;
		}
		if ( ! empty( $offers ) ) {
			$schema['offers'] = 1 === count( $offers ) ? $offers[0] : $offers;
		}

		// @since 0.13.0 — no aggregateRating or review markup. The scores and
		// quotes come from G2, Capterra and similar sites, and Google does
		// not accept republished reviews as review markup. Both stay
		// visible on the page.
		// @since 0.11.1 — AI Maturity Score is a single proprietary
		// metric with no review count behind it. Google flags
		// AggregateRating with ratingCount=1, so this emits it as a
		// PropertyValue additionalProperty instead.
		$maturity = isset( $meta->ai_maturity_score ) ? (int) $meta->ai_maturity_score : 0;
		$addl     = array();
		if ( $maturity > 0 ) {
			// @since 0.11.3 — minValue is the scale's floor (0), not the
			// lowest observed value, so Google can position the 1–10
			// score against its full range.
			$addl[] = array(
				'@type'    => 'PropertyValue',
				'name'     => __( 'AI Maturity Score', 'aifirstsaas' ),
				'value'    => $maturity,
				'minValue' => 0,
				'maxValue' => 10,
			);
		}
		if ( ! empty( $addl ) ) {
			$schema['additionalProperty'] = $addl;
		}

		return $schema;
	}

	/**
	 * Build Article schema for a comparison post.
	 *
	 * @since 0.7.0
	 * @param WP_Post $post Comparison post.
	 * @return array|null
	 */
	public function build_comparison_schema( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return null;
		}
		$schema = array(
			'@context'      => 'https://schema.org',
			'@type'         => 'Article',
			'headline'      => get_the_title( $post ),
			'url'           => get_permalink( $post ),
			'datePublished' => mysql2date( DATE_W3C, $post->post_date_gmt ?: $post->post_date ),
			'dateModified'  => mysql2date( DATE_W3C, $post->post_modified_gmt ?: $post->post_modified ),
		);
		$excerpt = get_the_excerpt( $post );
		if ( '' !== $excerpt ) {
			$schema['description'] = $excerpt;
		}

		$slugs = AIFirst_Comparison::get_tool_ids( $post->ID );
		$about = array();
		foreach ( $slugs as $slug ) {
			$meta = AIFirst_Query::tool_meta_by_id( $slug );
			if ( ! $meta ) {
				continue;
			}
			$about[] = array(
				'@type' => 'SoftwareApplication',
				'name'  => get_the_title( (int) $meta->post_id ),
				'url'   => get_permalink( (int) $meta->post_id ),
			);
		}
		if ( ! empty( $about ) ) {
			$schema['about'] = $about;
		}
		return $schema;
	}

	/**
	 * Build a CollectionPage + ItemList for a taxonomy archive.
	 *
	 * @since 0.7.0
	 * @param WP_Term $term     Term.
	 * @param string  $taxonomy Taxonomy slug.
	 * @return array|null
	 */
	public function build_tax_schema( $term, $taxonomy ) {
		if ( ! $term instanceof WP_Term ) {
			return null;
		}

		if ( 'aifirst_feature' === $taxonomy ) {
			$tools = AIFirst_Query::tools_with_feature( $term->slug );
		} else {
			$tools = get_posts(
				array(
					'post_type'      => 'aifirst_tool',
					'post_status'    => 'publish',
					'posts_per_page' => 50,
					'tax_query'      => array(
						array(
							'taxonomy' => $taxonomy,
							'field'    => 'term_id',
							'terms'    => (int) $term->term_id,
						),
					),
				)
			);
		}

		$items = array();
		$pos   = 1;
		foreach ( (array) $tools as $t ) {
			$post_id = isset( $t->post_id ) ? (int) $t->post_id : ( isset( $t->ID ) ? (int) $t->ID : 0 );
			if ( 0 === $post_id ) { continue; }
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $pos,
				'url'      => get_permalink( $post_id ),
				'name'     => get_the_title( $post_id ),
			);
			++$pos;
		}

		$schema = array(
			'@context' => 'https://schema.org',
			'@type'    => 'CollectionPage',
			'name'     => $term->name,
			'url'      => get_term_link( $term ),
		);
		if ( '' !== (string) $term->description ) {
			$schema['description'] = wp_strip_all_tags( $term->description );
		}
		if ( ! empty( $items ) ) {
			$schema['mainEntity'] = array(
				'@type'           => 'ItemList',
				'numberOfItems'   => count( $items ),
				'itemListElement' => $items,
			);
		}
		return $schema;
	}

	/**
	 * Build a CollectionPage + ItemList for the All Tools archive.
	 *
	 * @since 0.7.0
	 * @return array|null
	 */
	public function build_tools_archive_schema() {
		$tools = get_posts(
			array(
				'post_type'      => 'aifirst_tool',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$items = array();
		$pos   = 1;
		foreach ( $tools as $t ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $pos,
				'url'      => get_permalink( $t ),
				'name'     => get_the_title( $t ),
			);
			++$pos;
		}
		$schema = array(
			'@context' => 'https://schema.org',
			'@type'    => 'CollectionPage',
			'name'     => __( 'All Tools', 'aifirstsaas' ),
			'url'      => get_post_type_archive_link( 'aifirst_tool' ),
		);
		if ( ! empty( $items ) ) {
			$schema['mainEntity'] = array(
				'@type'           => 'ItemList',
				'numberOfItems'   => count( $items ),
				'itemListElement' => $items,
			);
		}
		return $schema;
	}

	/**
	 * Build BlogPosting schema for a core post.
	 *
	 * @since 0.7.0
	 * @param WP_Post $post Post.
	 * @return array|null
	 */
	public function build_post_schema( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return null;
		}
		$schema = array(
			'@context'      => 'https://schema.org',
			'@type'         => 'BlogPosting',
			'headline'      => get_the_title( $post ),
			'url'           => get_permalink( $post ),
			'datePublished' => mysql2date( DATE_W3C, $post->post_date_gmt ?: $post->post_date ),
			'dateModified'  => mysql2date( DATE_W3C, $post->post_modified_gmt ?: $post->post_modified ),
		);
		$excerpt = get_the_excerpt( $post );
		if ( '' !== $excerpt ) {
			$schema['description'] = $excerpt;
		}
		$author = get_userdata( (int) $post->post_author );
		if ( $author ) {
			$schema['author'] = array(
				'@type' => 'Person',
				'name'  => $author->display_name,
			);
		}
		if ( has_post_thumbnail( $post ) ) {
			$img = wp_get_attachment_image_url( get_post_thumbnail_id( $post ), 'large' );
			if ( $img ) {
				$schema['image'] = $img;
			}
		}
		return $schema;
	}

	/**
	 * BreadcrumbList schema.
	 *
	 * @since 0.7.0
	 * @param array $crumbs [{name,url}, …]
	 * @return array|null
	 */
	public function build_breadcrumbs_schema( $crumbs ) {
		if ( empty( $crumbs ) ) {
			return null;
		}
		$items = array();
		$pos   = 1;
		foreach ( $crumbs as $c ) {
			if ( empty( $c['name'] ) ) {
				continue;
			}
			$item = array(
				'@type'    => 'ListItem',
				'position' => $pos,
				'name'     => (string) $c['name'],
			);
			if ( ! empty( $c['url'] ) ) {
				$item['item'] = (string) $c['url'];
			}
			$items[] = $item;
			++$pos;
		}
		if ( empty( $items ) ) {
			return null;
		}
		return array(
			'@context'         => 'https://schema.org',
			'@type'            => 'BreadcrumbList',
			'itemListElement'  => $items,
		);
	}

	/**
	 * Build the crumb list used for a single tool page.
	 *
	 * @since 0.7.0
	 * @param WP_Post $post Tool post.
	 * @return array
	 */
	/**
	 * BreadcrumbList crumbs for the QV-driven virtual pages. Picks up
	 * /ai-radar/, /compare/, /features/, /categories/, /stack/, /submit/.
	 *
	 * @since 0.9.0
	 * @param string $qv_page Value of QV_PAGE.
	 * @return array
	 */
	protected function breadcrumbs_for_qv_page( $qv_page ) {
		$home = array( 'name' => __( 'Home', 'aifirstsaas' ), 'url' => home_url( '/' ) );
		switch ( $qv_page ) {
			case 'changelog':
				return array(
					$home,
					array( 'name' => __( 'AI Radar', 'aifirstsaas' ), 'url' => home_url( '/ai-radar/' ) ),
				);
			case 'compare':
				$crumbs = array(
					$home,
					array( 'name' => __( 'Compare', 'aifirstsaas' ), 'url' => home_url( '/compare/' ) ),
				);
				$slugs = AIFirst_Compare_Router::slugs_from_request();
				if ( count( $slugs ) >= 2 ) {
					$label = AIFirst_Compare_Router::label_from_url( AIFirst_Compare_Router::canonical_url( $slugs ) );
					if ( '' !== $label ) {
						$crumbs[] = array(
							'name' => $label,
							'url'  => AIFirst_Compare_Router::canonical_url( $slugs ),
						);
					}
				}
				return $crumbs;
			case 'features-index':
				return array(
					$home,
					array( 'name' => __( 'AI Features', 'aifirstsaas' ), 'url' => home_url( '/ai-features/' ) ),
				);
			case 'categories-index':
				return array(
					$home,
					array( 'name' => __( 'Categories', 'aifirstsaas' ), 'url' => home_url( '/categories/' ) ),
				);
			case 'stack':
				return array(
					$home,
					array( 'name' => __( 'My Stack', 'aifirstsaas' ), 'url' => home_url( '/stack/' ) ),
				);
			case 'submit':
				return array(
					$home,
					array( 'name' => __( 'Submit a tool', 'aifirstsaas' ), 'url' => home_url( '/submit/' ) ),
				);
		}
		return array();
	}

	protected function breadcrumbs_for_tool( $post ) {
		$crumbs = array(
			array( 'name' => __( 'Home', 'aifirstsaas' ), 'url' => home_url( '/' ) ),
			array( 'name' => __( 'Tools', 'aifirstsaas' ), 'url' => get_post_type_archive_link( 'aifirst_tool' ) ),
		);
		$cats = get_the_terms( $post->ID, 'aifirst_category' );
		if ( $cats && ! is_wp_error( $cats ) ) {
			$crumbs[] = array(
				'name' => $cats[0]->name,
				'url'  => get_term_link( $cats[0] ),
			);
		}
		$crumbs[] = array(
			'name' => get_the_title( $post ),
			'url'  => get_permalink( $post ),
		);
		return $crumbs;
	}

	/**
	 * FAQ schema from an aifirst_faq row set.
	 *
	 * @since 0.7.0
	 * @param array $rows aifirst_faq rows.
	 * @return array|null
	 */
	/**
	 * Resolve FAQ rows for a term, preferring editor-authored JSON on
	 * the term meta row over the tool-linked wp_aifirst_faq table.
	 *
	 * @since 0.12.0
	 * @param WP_Term $term     Term.
	 * @param string  $taxonomy Taxonomy.
	 * @return array
	 */
	protected function faq_rows_for_term( $term, $taxonomy ) {
		if ( ! ( $term instanceof WP_Term ) ) {
			return array();
		}
		$meta = 'aifirst_feature' === $taxonomy
			? AIFirst_Query::feature_meta( (int) $term->term_id )
			: AIFirst_Query::category_meta( (int) $term->term_id );
		if ( $meta && ! empty( $meta->faq ) ) {
			$pairs = AIFirst_Query::json_list( (string) $meta->faq );
			$rows  = array();
			foreach ( (array) $pairs as $p ) {
				if ( is_array( $p ) && ! empty( $p['q'] ) && ! empty( $p['a'] ) ) {
					$rows[] = (object) array( 'question' => (string) $p['q'], 'answer' => (string) $p['a'] );
				}
			}
			if ( ! empty( $rows ) ) {
				return $rows;
			}
		}
		return AIFirst_Query::faq( array( 'category_id' => $term->slug ) );
	}

	public function build_faq_block( $rows ) {
		if ( empty( $rows ) ) {
			return null;
		}
		$entities = array();
		foreach ( $rows as $f ) {
			if ( '' === trim( (string) $f->question ) || '' === trim( (string) $f->answer ) ) {
				continue;
			}
			$entities[] = array(
				'@type'          => 'Question',
				'name'           => (string) $f->question,
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => wp_strip_all_tags( (string) $f->answer ),
				),
			);
		}
		if ( empty( $entities ) ) {
			return null;
		}
		return array(
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'mainEntity' => $entities,
		);
	}

	/**
	 * Convenience: FAQ for a single tool.
	 *
	 * @since 0.7.0
	 * @param WP_Post $post Tool post.
	 * @return array|null
	 */
	protected function build_faq_for_tool( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return null;
		}
		$tool_id = get_post_meta( $post->ID, AIFirst_Intake::TOOL_ID_META_KEY, true );
		if ( '' === (string) $tool_id ) {
			$tool_id = $post->post_name;
		}
		return $this->build_faq_block( AIFirst_Query::faq( array( 'tool_id' => (string) $tool_id ) ) );
	}

	/**
	 * Emit one JSON-LD block.
	 *
	 * @since 0.7.0
	 * @param array $data Schema data.
	 * @return void
	 */
	protected function emit( $data ) {
		if ( empty( $data ) || ! is_array( $data ) ) {
			return;
		}
		$data = $this->decode_entities_deep( $data );
		$json = wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json ) {
			return;
		}
		echo "\n<script type=\"application/ld+json\">" . $json . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/**
	 * Walk a JSON-LD block tree and html_entity_decode every string.
	 *
	 * JSON-LD is JSON, not HTML, so "&amp;" inside applicationCategory
	 * or a term name is a parser trap, not valid escaping. Decode once
	 * at the serialization boundary so builders can keep using
	 * WordPress's normal HTML-entity-emitting helpers (get_the_title,
	 * $term->name, etc.) without littering decode calls everywhere.
	 *
	 * @since 0.11.4
	 * @param mixed $value Tree node.
	 * @return mixed Same node, entities decoded in every string leaf.
	 */
	protected function decode_entities_deep( $value ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $k => $v ) {
				$value[ $k ] = $this->decode_entities_deep( $v );
			}
			return $value;
		}
		if ( is_string( $value ) ) {
			return html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		return $value;
	}
}
