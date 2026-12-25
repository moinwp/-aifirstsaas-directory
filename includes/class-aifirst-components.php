<?php
/**
 * Reusable render functions for frontend templates.
 *
 * Every function echoes safely-escaped HTML. Keep logic here, not inline in
 * the template files.
 *
 * @package AIFirst
 * @since   0.4.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * AIFirst_Components.
 *
 * @since 0.4.0
 */
class AIFirst_Components {

	/**
	 * Render a 10-segment maturity bar given a score 0-10.
	 *
	 * @since 0.4.0
	 * @param int $score 0-10.
	 * @return void
	 */
	public static function maturity_bars( $score ) {
		$score = max( 0, min( 10, (int) $score ) );
		// @since 0.7.0 — `aifirst-bars--gradient` opts the row into the
		// red → amber → green ramp; omit to get the uniform-accent fill.
		$wrapper_class = 'aifirst-bars aifirst-bars--gradient';
		echo '<span class="' . esc_attr( $wrapper_class ) . '" aria-label="' . esc_attr( sprintf( /* translators: %d: score */ __( '%d of 10', 'aifirstsaas' ), $score ) ) . '">';
		for ( $i = 1; $i <= 10; $i++ ) {
			$cls = $i <= $score ? 'aifirst-bar aifirst-bar--on' : 'aifirst-bar';
			echo '<span class="' . esc_attr( $cls ) . '"></span>';
		}
		echo '</span>';
	}

	/**
	 * Render the Free-AI tri-state badge.
	 *
	 * @since 0.4.0
	 * @param int $state 0 no, 1 yes, 2 add-on.
	 * @return void
	 */
	public static function free_ai_badge( $state ) {
		$state = (int) $state;
		$map   = array(
			0 => array( 'no',     __( 'No', 'aifirstsaas' ) ),
			1 => array( 'yes',    __( 'Yes', 'aifirstsaas' ) ),
			2 => array( 'addon',  __( 'Add-on', 'aifirstsaas' ) ),
		);
		if ( ! isset( $map[ $state ] ) ) {
			$state = 0;
		}
		list( $cls, $label ) = $map[ $state ];
		printf(
			'<span class="aifirst-free-ai aifirst-free-ai--%1$s">%2$s %3$s</span>',
			esc_attr( $cls ),
			esc_html__( 'Free AI:', 'aifirstsaas' ),
			esc_html( $label )
		);
	}

	/**
	 * Render a plan pill (Free / Starter / Pro / Enterprise / …).
	 *
	 * @since 0.4.0
	 * @param string $plan Plan name.
	 * @return void
	 */
	public static function plan_pill( $plan ) {
		$plan = sanitize_text_field( (string) $plan );
		if ( '' === $plan ) {
			return;
		}
		$slug = sanitize_html_class( strtolower( str_replace( ' ', '-', $plan ) ) );
		printf(
			'<span class="aifirst-pill aifirst-pill--plan aifirst-plan--%1$s">%2$s</span>',
			esc_attr( $slug ),
			esc_html( $plan )
		);
	}

	/**
	 * Render a category pill (link to category page).
	 *
	 * @since 0.4.0
	 * @param WP_Term|null $term Term.
	 * @return void
	 */
	public static function category_pill( $term ) {
		if ( ! $term || is_wp_error( $term ) ) {
			return;
		}
		printf(
			'<a class="aifirst-pill aifirst-pill--category" href="%1$s">%2$s</a>',
			esc_url( get_term_link( $term ) ),
			esc_html( $term->name )
		);
	}

	/**
	 * Avatar circle (initials + color, falls back on the featured image).
	 *
	 * @since 0.4.0
	 * @param int    $post_id Post ID (optional, for featured image).
	 * @param string $initials Short initials.
	 * @param string $color   Hex color.
	 * @param int    $size    Pixel size.
	 * @return void
	 */
	public static function avatar( $post_id, $initials, $color, $size = 36 ) {
		$initials = sanitize_text_field( (string) $initials );
		$color    = preg_match( '/^#[A-Fa-f0-9]{6}$/', (string) $color ) ? $color : '#374151';
		$size     = (int) $size;

		// @since 0.8.8 — resolve a logo URL through the AIFirst_Logo
		// chain (manual → featured image → wp.org icon → favicon). The
		// initials circle is always rendered as the DOM floor; if a
		// candidate <img> loads it covers the circle, and if every
		// candidate errors the AIFirstLogoFallback JS helper removes
		// the <img> so the circle shows through again.
		$sources    = $post_id ? AIFirst_Logo::sources( (int) $post_id ) : array();
		$primary    = ! empty( $sources ) ? $sources[0] : '';
		$fallbacks  = count( $sources ) > 1 ? implode( '|', array_slice( $sources, 1 ) ) : '';
		$font_px    = (int) max( 10, round( $size * 0.36 ) );
		$has_logo   = '' !== $primary;

		$classes = 'aifirst-avatar';
		if ( $has_logo ) {
			$classes .= ' aifirst-avatar--has-logo';
		}

		// @since 0.11.4 — meaningful alt text for the logo image.
		// The initials circle sits under the <img> and would show
		// through to any SR user if the image failed to load, so the
		// alt here describes the image, not the branding fallback.
		$tool_name = $post_id ? (string) get_the_title( (int) $post_id ) : '';
		$logo_alt  = '' !== $tool_name
			? sprintf( /* translators: %s: tool name */ __( '%s logo', 'aifirstsaas' ), $tool_name )
			: __( 'Tool logo', 'aifirstsaas' );

		printf(
			'<span class="%1$s" style="width:%2$dpx;height:%2$dpx;background:%3$s;font-size:%4$dpx;">',
			esc_attr( $classes ),
			$size,
			esc_attr( $color ),
			$font_px
		);
		echo '<span class="aifirst-avatar__initials">' . esc_html( '' !== $initials ? $initials : '—' ) . '</span>';
		if ( $has_logo ) {
			printf(
				'<img class="aifirst-avatar__logo" src="%1$s" alt="%5$s" loading="lazy" decoding="async" referrerpolicy="no-referrer"%2$s onerror="window.AIFirstLogoFallback&&window.AIFirstLogoFallback(this)" />',
				esc_url( $primary ),
				'' !== $fallbacks ? ' data-sources="' . esc_attr( $fallbacks ) . '"' : '',
				$size,
				$font_px,
				esc_attr( $logo_alt )
			);
		}
		echo '</span>';
	}

	/**
	 * Render a tool card (list / grid item).
	 *
	 * @since 0.4.0
	 * @param WP_Post $post Post.
	 * @param object  $meta tool_meta row.
	 * @return void
	 */
	public static function tool_card( $post, $meta ) {
		$cats = get_the_terms( $post->ID, 'aifirst_category' );
		$cats = ( $cats && ! is_wp_error( $cats ) ) ? $cats : array();
		$cat  = ! empty( $cats ) ? $cats[0] : null;

		// On a category archive, surface the category the viewer is looking at
		// (if this tool is in it). Avoids every card showing the alphabetically
		// first category regardless of the page we are rendering.
		// @since 0.4.1
		if ( is_tax( 'aifirst_category' ) ) {
			$current = get_queried_object();
			if ( $current instanceof WP_Term ) {
				foreach ( $cats as $t ) {
					if ( (int) $t->term_id === (int) $current->term_id ) {
						$cat = $t;
						break;
					}
				}
			}
		}

		// 0.6.0: cards are now <div> containing a link-area and a sibling
		// stack-toggle button. Buttons cannot be legal children of an <a>,
		// so the card is composed, not nested.
		$tool_id  = $meta ? (string) $meta->tool_id : '';
		$permalink = get_permalink( $post );

		echo '<div class="aifirst-tool-card">';
		echo '<a class="aifirst-tool-card__link" href="' . esc_url( $permalink ) . '">';
		self::avatar( $post->ID, $meta ? $meta->initials : '', $meta ? $meta->avatar_color : '', 38 );
		echo '<span class="aifirst-tool-card__body">';
		echo '<span class="aifirst-tool-card__title">' . esc_html( get_the_title( $post ) ) . '</span>';
		echo '<span class="aifirst-tool-card__cat">' . esc_html( $cat ? $cat->name : '' ) . '</span>';
		echo '</span>';

		echo '<span class="aifirst-tool-card__meta">';
		if ( $meta ) {
			echo '<span class="aifirst-tool-card__score">' . esc_html( (int) $meta->ai_maturity_score ) . '/10</span>';
			self::maturity_bars( (int) $meta->ai_maturity_score );
			echo '<span class="aifirst-tool-card__freeai">';
			self::free_ai_badge( (int) $meta->ai_on_free_plan );
			echo '</span>';
			if ( $meta->last_verified ) {
				echo '<span class="aifirst-tool-card__verified">' . esc_html( sprintf( /* translators: %s: date */ __( 'Updated %s', 'aifirstsaas' ), mysql2date( 'M j', $meta->last_verified ) ) ) . '</span>';
			}
		}
		echo '<span class="aifirst-tool-card__view">' . esc_html__( 'View →', 'aifirstsaas' ) . '</span>';
		echo '</span>';
		echo '</a>';

		if ( '' !== $tool_id ) {
			self::stack_toggle_button( $tool_id, 'card' );
		}

		echo '</div>';
	}

	/**
	 * Alpine-powered FAQ accordion.
	 *
	 * @since 0.4.0
	 * @param array  $faq   Array of rows with question / answer.
	 * @param string $title Section title.
	 * @return void
	 */
	public static function faq_block( $faq, $title = '' ) {
		if ( empty( $faq ) ) {
			return;
		}
		if ( '' === $title ) {
			$title = __( 'Frequently Asked Questions', 'aifirstsaas' );
		}
		// @since 0.11.1 — open the first FAQ by default so at least
		// one answer is visible on initial render. All answers are
		// still present in the HTML (they always were); only the
		// x-cloak display:none default changes. Users can still
		// click any question to expand/collapse it.
		echo '<section class="aifirst-faq" x-data="{ open: 0 }">';
		echo '<h2 class="aifirst-faq__title">' . esc_html( $title ) . '</h2>';
		echo '<div class="aifirst-faq__list">';
		// @since 0.11.4 — the first answer is visible on initial
		// render (x-data sets open:0 above), so x-cloak would needlessly
		// hide it for the brief window before Alpine hydrates. Omit
		// x-cloak on index 0; keep it on the rest so they collapse
		// correctly before Alpine mounts.
		foreach ( $faq as $idx => $f ) {
			$i          = (int) $idx;
			$cloak_attr = 0 === $i ? '' : ' x-cloak';
			echo '<div class="aifirst-faq__item">';
			printf(
				'<button type="button" class="aifirst-faq__q" @click="open = open === %1$d ? null : %1$d" :aria-expanded="open === %1$d">',
				$i
			);
			echo '<span>' . esc_html( (string) $f->question ) . '</span>';
			echo '<span class="aifirst-faq__caret" x-text="open === ' . $i . ' ? \'−\' : \'+\'">+</span>';
			echo '</button>';
			echo '<div class="aifirst-faq__a" x-show="open === ' . $i . '"' . $cloak_attr . '>';
			echo wp_kses_post( (string) $f->answer );
			echo '</div>';
			echo '</div>';
		}
		echo '</div>';
		echo '</section>';
	}

	/**
	 * Breadcrumb trail for the tool detail page.
	 *
	 * @since 0.4.0
	 * @param array $trail Array of {label,url}.
	 * @return void
	 */
	public static function breadcrumbs( $trail ) {
		if ( empty( $trail ) ) {
			return;
		}
		echo '<nav class="aifirst-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumbs', 'aifirstsaas' ) . '">';
		$count = count( $trail );
		foreach ( $trail as $i => $crumb ) {
			$is_last = ( $i === $count - 1 );
			if ( ! empty( $crumb['url'] ) && ! $is_last ) {
				printf( '<a href="%s">%s</a>', esc_url( $crumb['url'] ), esc_html( $crumb['label'] ) );
			} else {
				printf( '<span>%s</span>', esc_html( $crumb['label'] ) );
			}
			if ( ! $is_last ) {
				echo '<span class="aifirst-breadcrumbs__sep">/</span>';
			}
		}
		echo '</nav>';
	}

	/**
	 * Newsletter signup form (stub — no backend yet).
	 *
	 * @since 0.4.0
	 * @return void
	 */
	public static function newsletter_form( $source = 'home', $scope = 'all', $scope_target = '' ) {
		$ajax_url = admin_url( 'admin-ajax.php' );
		// Factory config for the newsletter Alpine component.
		// @since 0.5.0
		$aifirst_cfg = array(
			'ajaxUrl'          => esc_url_raw( $ajax_url ),
			'errorText'        => __( 'Could not subscribe. Please try again.', 'aifirstsaas' ),
			'successText'      => __( 'Subscribed — check your inbox.', 'aifirstsaas' ),
			'networkErrorText' => __( 'Network error. Please try again.', 'aifirstsaas' ),
		);
		?>
		<form class="aifirst-newsletter" x-data="AIFirstNewsletter(<?php echo esc_attr( wp_json_encode( $aifirst_cfg ) ); ?>)" @submit.prevent="submit($event)" novalidate>
			<?php wp_nonce_field( 'aifirst_subscribe', 'aifirst_subscribe_nonce' ); ?>
			<input type="hidden" name="scope" value="<?php echo esc_attr( $scope ); ?>" />
			<input type="hidden" name="scope_target" value="<?php echo esc_attr( $scope_target ); ?>" />
			<input type="hidden" name="source" value="<?php echo esc_attr( $source ); ?>" />
			<p><input type="text" name="hp" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;" /></p>

			<div class="aifirst-newsletter__copy">
				<strong><?php esc_html_e( 'Get weekly AI feature updates', 'aifirstsaas' ); ?></strong>
				<span><?php esc_html_e( 'New features, plan changes, and maturity shifts — every Friday.', 'aifirstsaas' ); ?></span>
			</div>
			<div class="aifirst-newsletter__fields" x-show="!sent">
				<input type="email" name="email" required placeholder="you@company.com" x-model="email" :disabled="busy" />
				<button type="submit" :disabled="busy">
					<span x-show="!busy"><?php esc_html_e( 'Subscribe', 'aifirstsaas' ); ?></span>
					<span x-show="busy" x-cloak><?php esc_html_e( 'Sending…', 'aifirstsaas' ); ?></span>
				</button>
			</div>
			<p class="aifirst-newsletter__error" x-show="error" x-text="error" x-cloak></p>
			<div class="aifirst-newsletter__done" x-show="sent" x-cloak>
				✓ <?php esc_html_e( 'Subscribed! Check your inbox.', 'aifirstsaas' ); ?>
			</div>
		</form>
		<?php
	}

	/**
	 * Render the "Report a change" trigger + modal shell. The form posts to
	 * admin-post.php (see AIFirst_Reports).
	 *
	 * @since 0.4.0
	 * @param string $tool_id Slug.
	 * @return void
	 */
	public static function report_modal_trigger( $tool_id ) {
		$tool_id  = (string) $tool_id;
		$ajax_url = admin_url( 'admin-ajax.php' );

		// Factory config — JSON-safe, single-attribute. The multi-line
		// variant blew up in 0.4.1 because the encoded strings carried
		// double quotes that terminated the x-data attribute early.
		// @since 0.4.2
		$aifirst_cfg = array(
			'ajaxUrl'          => esc_url_raw( $ajax_url ),
			'errorText'        => __( 'Something went wrong. Please try again.', 'aifirstsaas' ),
			'successText'      => __( 'Thanks — your report was recorded.', 'aifirstsaas' ),
			'networkErrorText' => __( 'Network error. Please try again.', 'aifirstsaas' ),
		);
		?>
		<div class="aifirst-report" x-data="AIFirstReportModal(<?php echo esc_attr( wp_json_encode( $aifirst_cfg ) ); ?>)">
			<button
				type="button"
				class="aifirst-report__trigger"
				aria-label="<?php esc_attr_e( 'Report a change for this tool', 'aifirstsaas' ); ?>"
				aria-haspopup="dialog"
				:aria-expanded="open ? 'true' : 'false'"
				@click="open = true">
				<?php esc_html_e( 'Report a change', 'aifirstsaas' ); ?>
			</button>

			<div class="aifirst-modal" x-show="open" x-cloak @keydown.escape.window="open = false">
				<div class="aifirst-modal__backdrop" @click="open = false"></div>
				<div class="aifirst-modal__dialog" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Report a change', 'aifirstsaas' ); ?>">
					<form @submit.prevent="submit($event)" novalidate>
						<input type="hidden" name="tool_id" value="<?php echo esc_attr( $tool_id ); ?>" />
						<?php wp_nonce_field( 'aifirst_report_' . $tool_id, 'aifirst_report_nonce' ); ?>
						<p><input type="text" name="hp" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;" aria-hidden="true" /></p>
						<div class="aifirst-h2" style="color:var(--aif-text);"><?php esc_html_e( 'Report a change', 'aifirstsaas' ); ?></div>
						<label>
							<span><?php esc_html_e( 'What needs fixing?', 'aifirstsaas' ); ?></span>
							<select name="kind" required>
								<option value="wrong_info"><?php esc_html_e( 'Wrong info', 'aifirstsaas' ); ?></option>
								<option value="pricing_changed"><?php esc_html_e( 'Pricing changed', 'aifirstsaas' ); ?></option>
								<option value="feature_added"><?php esc_html_e( 'Feature added', 'aifirstsaas' ); ?></option>
								<option value="feature_removed"><?php esc_html_e( 'Feature removed', 'aifirstsaas' ); ?></option>
								<option value="other"><?php esc_html_e( 'Other', 'aifirstsaas' ); ?></option>
							</select>
						</label>
						<label>
							<span><?php esc_html_e( 'Details', 'aifirstsaas' ); ?></span>
							<textarea name="body" rows="4" required maxlength="2000"></textarea>
						</label>
						<label>
							<span><?php esc_html_e( 'Your email (optional)', 'aifirstsaas' ); ?></span>
							<input type="email" name="email" maxlength="190" />
						</label>
						<p class="aifirst-modal__error" x-show="error" x-text="error" x-cloak></p>
						<div class="aifirst-modal__actions">
							<button type="button" @click="open = false" class="aifirst-btn aifirst-btn--ghost"><?php esc_html_e( 'Cancel', 'aifirstsaas' ); ?></button>
							<button type="submit" class="aifirst-btn aifirst-btn--primary" :disabled="busy">
								<span x-show="!busy"><?php esc_html_e( 'Send report', 'aifirstsaas' ); ?></span>
								<span x-show="busy" x-cloak><?php esc_html_e( 'Sending…', 'aifirstsaas' ); ?></span>
							</button>
						</div>
					</form>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Format a date YYYY-MM-DD for display.
	 *
	 * @since 0.4.0
	 * @param string $date YYYY-MM-DD.
	 * @return string
	 */
	public static function date_display( $date ) {
		$date = (string) $date;
		if ( '' === $date ) {
			return '';
		}
		return mysql2date( get_option( 'date_format', 'M j, Y' ), $date );
	}

	/**
	 * "By the Numbers" paragraph for a feature term.
	 *
	 * Composes a factual single paragraph from the feature_stats()
	 * aggregate. Returns '' when the total is zero or inputs are
	 * missing — the template keys the whole section off a non-empty
	 * return. Nothing here is editorialised; the brief wants numbers
	 * only.
	 *
	 * @since 0.12.0
	 * @param WP_Term $term  Feature term.
	 * @param array   $stats Return of AIFirst_Query::feature_stats().
	 * @return string
	 */
	public static function feature_by_the_numbers_paragraph( $term, array $stats ) {
		$total = isset( $stats['total'] ) ? (int) $stats['total'] : 0;
		if ( $total <= 0 || ! ( $term instanceof WP_Term ) ) {
			return '';
		}
		$parts = array();

		$parts[] = sprintf(
			/* translators: 1: tool count 2: feature name */
			_n(
				'%1$s tool in our catalogue ships %2$s.',
				'%1$s tools in our catalogue ship %2$s.',
				$total,
				'aifirstsaas'
			),
			esc_html( number_format_i18n( $total ) ),
			esc_html( $term->name )
		);

		$native = (int) ( $stats['native_count'] ?? 0 );
		$third  = (int) ( $stats['thirdparty_count'] ?? 0 );
		if ( $native > 0 || $third > 0 ) {
			$parts[] = sprintf(
				/* translators: 1: native count 2: third-party count */
				esc_html__( 'Of those, %1$s are native integrations and %2$s run on third-party stacks.', 'aifirstsaas' ),
				esc_html( number_format_i18n( $native ) ),
				esc_html( number_format_i18n( $third ) )
			);
		}

		$free = (int) ( $stats['free_count'] ?? 0 );
		if ( $free > 0 ) {
			$parts[] = sprintf(
				/* translators: %s: free-plan count */
				esc_html__( '%s make it available on a free plan.', 'aifirstsaas' ),
				esc_html( number_format_i18n( $free ) )
			);
		}

		$avg = isset( $stats['avg_score'] ) ? (float) $stats['avg_score'] : 0.0;
		if ( $avg > 0 ) {
			$parts[] = sprintf(
				/* translators: %s: average maturity score (0-10, one decimal) */
				esc_html__( 'Average AI maturity across this feature is %s out of 10.', 'aifirstsaas' ),
				esc_html( number_format_i18n( $avg, 1 ) )
			);
		}

		$top_tools = isset( $stats['top_tools'] ) && is_array( $stats['top_tools'] ) ? array_slice( $stats['top_tools'], 0, 3 ) : array();
		if ( ! empty( $top_tools ) ) {
			$names = array();
			foreach ( $top_tools as $t ) {
				if ( is_array( $t ) ) {
					if ( ! empty( $t['title'] ) ) {
						$names[] = (string) $t['title'];
					} elseif ( ! empty( $t['name'] ) ) {
						$names[] = (string) $t['name'];
					}
				} elseif ( is_object( $t ) && ! empty( $t->post_title ) ) {
					$names[] = (string) $t->post_title;
				}
			}
			if ( ! empty( $names ) ) {
				$parts[] = sprintf(
					/* translators: %s: tool names, comma separated */
					esc_html__( 'The highest-maturity implementations today are %s.', 'aifirstsaas' ),
					esc_html( implode( ', ', $names ) )
				);
			}
		}

		$top_cats = isset( $stats['top_categories'] ) && is_array( $stats['top_categories'] ) ? array_slice( $stats['top_categories'], 0, 2 ) : array();
		if ( ! empty( $top_cats ) ) {
			$names = array();
			foreach ( $top_cats as $c ) {
				if ( is_array( $c ) && ! empty( $c['name'] ) ) {
					$names[] = (string) $c['name'];
				} elseif ( is_object( $c ) && ! empty( $c->name ) ) {
					$names[] = (string) $c->name;
				}
			}
			if ( ! empty( $names ) ) {
				$parts[] = sprintf(
					/* translators: %s: category names, comma separated */
					esc_html__( 'It is most common in %s.', 'aifirstsaas' ),
					esc_html( implode( ' and ', $names ) )
				);
			}
		}

		return implode( ' ', $parts );
	}

	/**
	 * Comparison card used in the tool sidebar and the home trending rail.
	 *
	 * @since 0.5.0
	 * @param WP_Post $post Comparison post.
	 * @return void
	 */
	public static function comparison_link_row( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		$slugs = AIFirst_Comparison::get_tool_ids( $post->ID );
		$names = array();
		foreach ( $slugs as $slug ) {
			$m = AIFirst_Query::tool_meta_by_id( $slug );
			if ( $m ) {
				$names[] = get_the_title( (int) $m->post_id );
			}
		}
		$label = ! empty( $names ) ? implode( ' vs ', $names ) : get_the_title( $post );
		printf(
			'<a class="aifirst-cmp-row" href="%s"><span>%s</span><span class="aifirst-cmp-row__arrow">→</span></a>',
			esc_url( get_permalink( $post ) ),
			esc_html( $label )
		);
	}

	/**
	 * Tool sidebar: list up to N published comparisons that include this tool.
	 *
	 * @since 0.5.0
	 * @param string $tool_id tool_id slug.
	 * @param int    $limit   Max rows.
	 * @return void
	 */
	public static function tool_comparisons_sidebar( $tool_id, $limit = 5 ) {
		$list = AIFirst_Query::comparisons_for_tool( $tool_id, $limit );
		if ( empty( $list ) ) {
			return;
		}
		echo '<div class="aifirst-card"><strong>' . esc_html__( 'Related comparisons', 'aifirstsaas' ) . '</strong>';
		foreach ( $list as $p ) {
			self::comparison_link_row( $p );
		}
		echo '</div>';
	}

	/**
	 * Home "Trending Comparisons" section.
	 *
	 * @since 0.5.0
	 * @param int $limit Max rows.
	 * @return void
	 */
	public static function trending_comparisons( $limit = 6 ) {
		$list = AIFirst_Query::trending_comparisons( $limit );
		if ( empty( $list ) ) {
			echo '<p class="aifirst-lead">' . esc_html__( 'No comparisons published yet.', 'aifirstsaas' ) . '</p>';
			return;
		}
		echo '<div class="aifirst-trending">';
		foreach ( $list as $p ) {
			self::comparison_link_row( $p );
		}
		echo '</div>';
	}

	/**
	 * Related AI tools block (used on core WP posts).
	 *
	 * @since 0.5.0
	 * @param string[] $tool_ids tool_id slugs.
	 * @return void
	 */
	/**
	 * Add-to-stack button. Reads/writes the aifirst_stack cookie entirely
	 * on the client via the AIFirstStackToggle Alpine factory and the
	 * shared Alpine.store('stack'). No AJAX, no server round-trip.
	 *
	 * @since 0.6.0
	 * @param string $tool_id tool_id slug.
	 * @param string $variant 'card' or 'hero'.
	 * @return void
	 */
	public static function stack_toggle_button( $tool_id, $variant = 'hero' ) {
		$tool_id = sanitize_title( (string) $tool_id );
		if ( '' === $tool_id ) {
			return;
		}
		$cfg = array(
			'toolId'      => $tool_id,
			'addLabel'    => __( '+ Add to my stack', 'aifirstsaas' ),
			'inLabel'     => __( '✓ In your stack', 'aifirstsaas' ),
			'fullMsg'     => __( 'Your stack is full (max 50 tools).', 'aifirstsaas' ),
			'addedMsg'    => __( 'Added to your stack.', 'aifirstsaas' ),
			'removedMsg'  => __( 'Removed from your stack.', 'aifirstsaas' ),
		);
		$class = 'aifirst-stack-btn aifirst-stack-btn--' . sanitize_html_class( $variant );
		printf(
			'<button type="button" class="%1$s" x-data="AIFirstStackToggle(%2$s)" @click.stop.prevent="toggle()" :class="inStack && \'is-in\'" x-text="inStack ? cfg.inLabel : cfg.addLabel">%3$s</button>',
			esc_attr( $class ),
			esc_attr( wp_json_encode( $cfg ) ),
			esc_html( $cfg['addLabel'] )
		);
	}

	/**
	 * Floating header badge linking to /stack/. Count comes from the
	 * shared Alpine.store('stack') so it updates live when any button
	 * toggles.
	 *
	 * @since 0.6.0
	 * @return void
	 */
	/**
	 * Plain "Submit" nav menu item. Returned as a string so the caller
	 * can append it to wp_nav_menu_items. Inherits the theme's menu-
	 * item styling; only exposes a class name for optional targeting.
	 *
	 * @since 0.8.1
	 * @return string
	 */
	public static function submit_nav_item() {
		return sprintf(
			'<li class="menu-item aifirst-nav-submit"><a href="%s">%s</a></li>',
			esc_url( home_url( '/submit/' ) ),
			esc_html__( 'Submit', 'aifirstsaas' )
		);
	}

	/**
	 * Dark-mode toggle button. Three-state cycle: System → Light → Dark.
	 * Persists to localStorage[aifirst_theme]; the FOUC-prevention inline
	 * script in <head> applies the stored choice before paint.
	 *
	 * @since 0.7.0
	 * @return void
	 */
	public static function dark_mode_toggle() {
		$cfg = array(
			'systemLabel' => __( '☾ System', 'aifirstsaas' ),
			'lightLabel'  => __( '☀ Light', 'aifirstsaas' ),
			'darkLabel'   => __( '☽ Dark', 'aifirstsaas' ),
		);
		?>
		<button type="button" class="aifirst-theme-toggle"
			x-data="AIFirstThemeToggle(<?php echo esc_attr( wp_json_encode( $cfg ) ); ?>)"
			x-init="init()"
			@click="cycle()"
			x-text="label"
			:aria-label="label"
			:title="label"><?php echo esc_html( $cfg['systemLabel'] ); ?></button>
		<?php
	}

	public static function stack_header_badge() {
		$url = esc_url( home_url( '/stack/' ) );
		?>
		<a class="aifirst-stack-badge" href="<?php echo $url; // phpcs:ignore WordPress.Security.EscapeOutput ?>"
			x-data="{}"
			x-show="$store.aifStack && $store.aifStack.count > 0"
			x-cloak>
			<?php esc_html_e( 'My Stack', 'aifirstsaas' ); ?>
			<span class="aifirst-stack-badge__count" x-text="$store.aifStack.count">0</span>
		</a>
		<?php
	}

	public static function related_tools_block( $tool_ids ) {
		if ( empty( $tool_ids ) || ! is_array( $tool_ids ) ) {
			return;
		}
		echo '<section class="aifirst-related-tools">';
		echo '<h2 class="aifirst-h3">' . esc_html__( 'Related AI tools', 'aifirstsaas' ) . '</h2>';
		echo '<div class="aifirst-related-tools__grid">';
		foreach ( $tool_ids as $slug ) {
			$slug = sanitize_title( (string) $slug );
			if ( '' === $slug ) { continue; }
			$meta = AIFirst_Query::tool_meta_by_id( $slug );
			if ( ! $meta ) { continue; }
			$post = get_post( (int) $meta->post_id );
			if ( ! $post ) { continue; }
			self::tool_card( $post, $meta );
		}
		echo '</div></section>';
	}

	/**
	 * Render the AIFirstSaaS brand mark.
	 *
	 * Reads one of the shipped SVGs from assets/logos/ and echoes it
	 * inline so it can inherit `currentColor`, sit responsively, and
	 * participate in theme CSS without a separate <img> fetch.
	 *
	 * @since 0.8.4
	 * @param array $args {
	 *     @type string $variant  'color' | 'mono-dark' | 'mono-light' | 'lockup'. Default 'color'.
	 *     @type int    $size     Pixel width. Height follows via viewBox. Default 32.
	 *     @type string $class    Extra CSS classes. Default ''.
	 *     @type string $alt      Accessible label. Default 'AIFirstSaaS'.
	 * }
	 * @return void
	 */
	public static function brand_mark( $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'variant' => 'color',
				'size'    => 32,
				'class'   => '',
				'alt'     => __( 'AIFirstSaaS', 'aifirstsaas' ),
			)
		);
		$allowed = array( 'color', 'mono-dark', 'mono-light', 'lockup' );
		if ( ! in_array( $args['variant'], $allowed, true ) ) {
			$args['variant'] = 'color';
		}
		$file = 'lockup' === $args['variant']
			? AIFIRST_PLUGIN_DIR . 'assets/logos/lockup-horizontal.svg'
			: AIFIRST_PLUGIN_DIR . 'assets/logos/mark-' . $args['variant'] . '.svg';
		if ( ! is_readable( $file ) ) {
			return;
		}
		$svg = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( '' === $svg ) {
			return;
		}

		// Strip the leading XML declaration (not needed inline) and
		// the outer SVG element's width/height so our size wins.
		$svg = preg_replace( '/^<\?xml[^>]*\?>\s*/', '', $svg );
		$svg = preg_replace( '/\s(width|height)="[^"]*"/', '', $svg, 2 );

		$size   = max( 12, min( 1024, (int) $args['size'] ) );
		$height = 'lockup' === $args['variant'] ? (int) round( $size * 80 / 360 ) : $size;
		$class  = trim( 'aifirst-brand aifirst-brand--' . sanitize_html_class( $args['variant'] ) . ' ' . sanitize_html_class( (string) $args['class'] ) );

		// Inject the class, our dimensions, and the accessible label.
		$label = esc_attr( (string) $args['alt'] );
		$svg   = preg_replace(
			'/<svg\b/',
			'<svg class="' . esc_attr( $class ) . '" width="' . (int) $size . '" height="' . (int) $height . '" aria-label="' . $label . '"',
			$svg,
			1
		);
		// The SVG came from the plugin's own assets dir — safe to echo
		// inline. The injection only sets attributes we control.
		echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/**
	 * Resolve the outbound `rel` attribute for a tool's website link.
	 *
	 * Order of precedence:
	 *   1. Per-tool choice (`_aifirst_link_follow` post meta: dofollow | nofollow)
	 *   2. Site-wide default (`aifirst_link_follow` option: dofollow | nofollow)
	 *
	 * `noopener noreferrer` is always included because every call site
	 * is `target="_blank"`.
	 *
	 * @since 0.8.6
	 * @param int|string $tool Post ID or tool_id slug.
	 * @return string e.g. "noopener noreferrer nofollow"
	 */
	public static function link_rel( $tool ) {
		$post_id = 0;
		if ( is_numeric( $tool ) ) {
			$post_id = (int) $tool;
		} elseif ( is_string( $tool ) && '' !== $tool ) {
			$meta = AIFirst_Query::tool_meta_by_id( sanitize_title( $tool ) );
			if ( $meta ) {
				$post_id = (int) $meta->post_id;
			}
		}

		$choice = $post_id > 0
			? AIFirst_Tool_Metabox::get_choice( $post_id )
			: 'default';

		if ( 'default' === $choice ) {
			$choice = (string) get_option( 'aifirst_link_follow', 'nofollow' );
		}

		$rel = 'noopener noreferrer';
		if ( 'nofollow' === $choice ) {
			$rel .= ' nofollow';
		}
		return $rel;
	}

	/**
	 * Icon-only data URL for the WP admin menu. 20×20 SVG encoded
	 * with the mono-light variant so it inherits WP's admin-menu
	 * `currentColor` when hovered.
	 *
	 * @since 0.8.4
	 * @return string `data:image/svg+xml;utf8,...`
	 */
	public static function brand_menu_icon_data_url() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 80 80">'
			. '<rect x="8" y="46" width="52" height="26" rx="7" fill="currentColor" opacity="0.4"/>'
			. '<rect x="14" y="32" width="52" height="26" rx="7" fill="currentColor" opacity="0.7"/>'
			. '<rect x="20" y="18" width="52" height="26" rx="7" fill="currentColor"/>'
			. '<path d="M60 6 C61.4 18, 65 21.6, 77 23 C65 24.4, 61.4 28, 60 40 C58.6 28, 55 24.4, 43 23 C55 21.6, 58.6 18, 60 6 Z" fill="currentColor"/>'
			. '</svg>';
		return 'data:image/svg+xml;utf8,' . rawurlencode( $svg );
	}
}
