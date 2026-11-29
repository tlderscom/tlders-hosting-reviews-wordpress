<?php
namespace TLDers\HostingReviews;

use TLDers\Core\Features;
use TLDers\Core\Fields;
use TLDers\Core\Format;
use TLDers\Core\Module as Base;
use TLDers\Hosting\Provider;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class Module extends Base {

	public function slug(): string {
		return 'reviews';
	}

	public function name(): string {
		return 'TLDers Hosting Reviews';
	}

	public function version(): string {
		return '0.2.0';
	}

	public function description(): string {
		return __( 'Hosting reviews, scorecards and visitor ratings.', 'tlders-hosting-reviews' );
	}

	public function shortcodes(): array {
		return array( 'tlders_review', 'tlders_review_table' );
	}

	protected function menu_title(): string {
		return __( 'Reviews', 'tlders-hosting-reviews' );
	}

	public function free_features(): array {
		return array(
			__( 'Criteria scorecard with pros, cons, verdict and "best for"', 'tlders-hosting-reviews' ),
			__( 'Review structured data (schema.org)', 'tlders-hosting-reviews' ),
			__( 'Visitor star ratings on provider pages', 'tlders-hosting-reviews' ),
			__( 'Ranked best-hosts table', 'tlders-hosting-reviews' ),
		);
	}

	public function pro_features(): array {
		return array(
			'reviews.criteria' => array( 'label' => __( 'Visitor ratings per criterion', 'tlders-hosting-reviews' ), 'description' => __( 'Visitors rate each criterion; their averages show next to your scores.', 'tlders-hosting-reviews' ) ),
			'reviews.log' => array( 'label' => __( 'Review update log', 'tlders-hosting-reviews' ), 'description' => __( 'A dated "Updated on …" log on the scorecard, with price changes added automatically.', 'tlders-hosting-reviews' ) ),
			'reviews.faq' => array( 'label' => __( 'Review FAQ', 'tlders-hosting-reviews' ), 'description' => __( 'Questions and answers under each review, with FAQ structured data.', 'tlders-hosting-reviews' ) ),
			'reviews.authors' => array( 'label' => __( 'Several reviewers', 'tlders-hosting-reviews' ), 'description' => __( 'Credit one or more reviewers, with author boxes and Person structured data.', 'tlders-hosting-reviews' ) ),
		);
	}

	public function settings_fields(): array {
		return array(
			'criteria'     => array( 'type' => 'textarea', 'label' => __( 'Scoring criteria', 'tlders-hosting-reviews' ), 'default' => "Performance\nUptime & reliability\nSupport\nPricing & value\nEase of use\nFeatures", 'description' => __( 'One per line, scored 0–10. The overall score is their average.', 'tlders-hosting-reviews' ) ),
			'position'     => array( 'type' => 'select', 'label' => __( 'Scorecard on provider pages', 'tlders-hosting-reviews' ), 'default' => 'bottom', 'options' => array( 'top' => __( 'Above the content', 'tlders-hosting-reviews' ), 'bottom' => __( 'Below the content', 'tlders-hosting-reviews' ), 'off' => __( 'Off (use [tlders_review])', 'tlders-hosting-reviews' ) ) ),
			'sync_rating'  => array( 'type' => 'checkbox', 'label' => __( 'Update the provider rating', 'tlders-hosting-reviews' ), 'default' => true, 'description' => __( 'Copies the overall score (as stars out of 5) to the provider, so directories and comparisons use it.', 'tlders-hosting-reviews' ) ),
			'schema'       => array( 'type' => 'checkbox', 'label' => __( 'Review structured data', 'tlders-hosting-reviews' ), 'default' => true, 'description' => __( 'Adds schema.org Review JSON-LD to provider pages.', 'tlders-hosting-reviews' ) ),
			'user_ratings' => array( 'type' => 'checkbox', 'label' => __( 'Visitor ratings', 'tlders-hosting-reviews' ), 'default' => true, 'description' => __( 'Adds a 1–5 star field to comments on provider pages (comments must be open).', 'tlders-hosting-reviews' ) ),
		);
	}

	public function criteria(): array {
		return Review::criteria( (string) $this->setting( 'criteria' ) );
	}

	protected function hooks(): void {
		add_action( 'add_meta_boxes_' . Review::HOST_CPT, array( $this, 'add_meta_box' ) );
		add_action( 'save_post_' . Review::HOST_CPT, array( $this, 'save' ), 20, 2 ); // After the provider's own fields.
		add_filter( 'the_content', array( $this, 'single_content' ), 14 );
		add_action( 'wp_head', array( $this, 'print_schema' ) );
		add_action( 'comment_form_logged_in_after', array( $this, 'rating_field' ) );
		add_action( 'comment_form_after_fields', array( $this, 'rating_field' ) );
		add_action( 'comment_post', array( $this, 'save_rating' ) );
		add_filter( 'comment_text', array( $this, 'comment_stars' ), 10, 2 );
		add_filter( 'preprocess_comment', array( $this, 'require_rating' ) );
	}

	public function init(): void {
		if ( $this->setting( 'user_ratings' ) ) {
			add_post_type_support( Review::HOST_CPT, 'comments' ); // Provider pages need comments for visitor ratings.
		}
		add_shortcode( 'tlders_review', array( $this, 'shortcode_review' ) );
		add_shortcode( 'tlders_review_table', array( $this, 'shortcode_table' ) );
	}

	/* -------------------------------------------------------------- Editing */

	public function add_meta_box(): void {
		add_meta_box( 'tlders_review', __( 'Review scorecard', 'tlders-hosting-reviews' ), array( $this, 'render_meta_box' ), Review::HOST_CPT, 'normal', 'default' );
	}

	public function render_meta_box( WP_Post $post ): void {
		wp_nonce_field( 'tlders_review_save', 'tlders_review_nonce' );
		$scores = get_post_meta( $post->ID, Review::PREFIX . 'scores', true );
		$scores = is_array( $scores ) ? $scores : array();
		echo '<table class="form-table" role="presentation"><tbody>';
		foreach ( $this->criteria() as $key => $label ) {
			printf(
				'<tr><th><label for="tlders_rev_%1$s">%2$s</label></th><td><input type="number" id="tlders_rev_%1$s" name="tlders_review[scores][%1$s]" min="0" max="10" step="0.1" value="%3$s" class="small-text"> / 10</td></tr>',
				esc_attr( $key ),
				esc_html( $label ),
				esc_attr( isset( $scores[ $key ] ) ? (string) $scores[ $key ] : '' )
			);
		}
		$text = array(
			'best_for' => array( __( 'Best for', 'tlders-hosting-reviews' ), 'text', __( 'e.g. Beginners launching a first WordPress site', 'tlders-hosting-reviews' ) ),
			'pros'     => array( __( 'Pros', 'tlders-hosting-reviews' ), 'lines', __( 'One per line.', 'tlders-hosting-reviews' ) ),
			'cons'     => array( __( 'Cons', 'tlders-hosting-reviews' ), 'lines', __( 'One per line.', 'tlders-hosting-reviews' ) ),
			'verdict'  => array( __( 'Verdict', 'tlders-hosting-reviews' ), 'lines', '' ),
			'reviewed' => array( __( 'Reviewed on', 'tlders-hosting-reviews' ), 'date', '' ),
		);
		foreach ( $text as $key => [ $label, $kind, $help ] ) {
			$value = (string) get_post_meta( $post->ID, Review::PREFIX . $key, true );
			echo '<tr><th><label for="tlders_rev_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
			if ( 'lines' === $kind ) {
				printf( '<textarea id="tlders_rev_%1$s" name="tlders_review[%1$s]" rows="4" class="large-text">%2$s</textarea>', esc_attr( $key ), esc_textarea( $value ) );
			} else {
				printf( '<input type="%3$s" id="tlders_rev_%1$s" name="tlders_review[%1$s]" value="%2$s" class="regular-text">', esc_attr( $key ), esc_attr( $value ), 'date' === $kind ? 'date' : 'text' );
			}
			echo $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '';
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		/** Extra review fields (TLDers Pro adds the FAQ, update log and reviewers here). */
		do_action( 'tlders_review_meta_box', $post );
	}

	public function save( int $post_id, WP_Post $post ): void {
		if ( ! Fields::can_save( $post_id, 'tlders_review_nonce', 'tlders_review_save' ) ) {
			return;
		}
		$in     = Fields::posted( 'tlders_review' );
		$scores = array();
		foreach ( array_keys( $this->criteria() ) as $key ) {
			$raw = $in['scores'][ $key ] ?? '';
			if ( is_numeric( $raw ) ) {
				$scores[ $key ] = round( max( 0, min( 10, (float) $raw ) ), 1 );
			}
		}
		$scores ? update_post_meta( $post_id, Review::PREFIX . 'scores', $scores ) : delete_post_meta( $post_id, Review::PREFIX . 'scores' );
		foreach ( array( 'pros' => 'textarea', 'cons' => 'textarea', 'verdict' => 'textarea', 'best_for' => 'string', 'reviewed' => 'date' ) as $key => $type ) {
			$v = Fields::sanitize( array( 'type' => $type ), $in[ $key ] ?? '' );
			'' === $v ? delete_post_meta( $post_id, Review::PREFIX . $key ) : update_post_meta( $post_id, Review::PREFIX . $key, $v );
		}
		$this->sync_rating( $post_id );
		do_action( 'tlders_review_saved', $post_id, $in );
	}

	/** Overall score (0–10) -> provider rating (0–5). */
	public function sync_rating( int $post_id ): void {
		if ( ! $this->setting( 'sync_rating' ) ) {
			return;
		}
		$review = Review::get( $post_id, $this->criteria() );
		if ( $review && null !== $review['overall'] ) {
			update_post_meta( $post_id, Provider::META_PREFIX . 'rating', round( $review['overall'] / 2, 1 ) );
		}
	}

	/* ------------------------------------------------------------ Rendering */

	public function scorecard( array $provider, array $review ): string {
		$html = '<section class="tlders-review" aria-label="' . esc_attr( sprintf( /* translators: %s provider */ __( '%s review scorecard', 'tlders-hosting-reviews' ), $provider['name'] ) ) . '">';
		$html .= '<header class="tlders-review__head">';
		if ( null !== $review['overall'] ) {
			$html .= '<div class="tlders-review__score"><span class="tlders-review__num">' . esc_html( number_format_i18n( $review['overall'], 1 ) ) . '<small>/10</small></span><span class="tlders-review__label">' . esc_html( Review::label( $review['overall'] ) ) . '</span></div>';
		}
		$html .= '<div><h2 class="tlders-review__title">' . esc_html( sprintf( /* translators: %s provider */ __( '%s review', 'tlders-hosting-reviews' ), $provider['name'] ) ) . '</h2>';
		if ( $review['best_for'] ) {
			$html .= '<p class="tlders-review__best"><strong>' . esc_html__( 'Best for:', 'tlders-hosting-reviews' ) . '</strong> ' . esc_html( $review['best_for'] ) . '</p>';
		}
		if ( $review['users']['count'] ) {
			/* translators: %d number of ratings */
			$html .= '<p class="tlders-review__users">' . Format::stars( $review['users']['average'] ) . ' ' . esc_html( sprintf( _n( '%d visitor rating', '%d visitor ratings', $review['users']['count'], 'tlders-hosting-reviews' ), $review['users']['count'] ) ) . '</p>';
		}
		$html .= '</div></header>';

		if ( $review['scores'] ) {
			$html .= '<dl class="tlders-review__bars">';
			foreach ( $review['scores'] as $key => $s ) {
				$pct   = (int) round( $s['score'] * 10 );
				$html .= '<div class="tlders-review__bar"><dt>' . esc_html( $s['label'] ) . '</dt><dd><span class="tlders-review__track"><span style="width:' . $pct . '%"></span></span> <b>' . esc_html( number_format_i18n( $s['score'], 1 ) ) . '</b>' . apply_filters( 'tlders_review_bar_extra', '', $key, $provider, $review ) . '</dd></div>';
			}
			$html .= '</dl>';
		}
		if ( $review['pros'] || $review['cons'] ) {
			$html .= '<div class="tlders-review__pc">';
			foreach ( array( 'pros' => __( 'Pros', 'tlders-hosting-reviews' ), 'cons' => __( 'Cons', 'tlders-hosting-reviews' ) ) as $key => $title ) {
				if ( $review[ $key ] ) {
					$html .= '<div class="tlders-review__' . $key . '"><h3>' . esc_html( $title ) . '</h3><ul><li>' . implode( '</li><li>', array_map( 'esc_html', $review[ $key ] ) ) . '</li></ul></div>';
				}
			}
			$html .= '</div>';
		}
		if ( $review['verdict'] ) {
			$html .= '<div class="tlders-review__verdict"><h3>' . esc_html__( 'Verdict', 'tlders-hosting-reviews' ) . '</h3>' . wpautop( esc_html( $review['verdict'] ) ) . '</div>';
		}
		/** Extra scorecard sections (HTML), e.g. reviewers, FAQ and update log. */
		$html .= (string) apply_filters( 'tlders_review_sections', '', $provider, $review );
		$html .= '<footer class="tlders-review__foot">';
		if ( $provider['visit_url'] ) {
			$is_aff = '' !== (string) get_post_meta( $provider['id'], Provider::META_PREFIX . 'affiliate_url', true );
			/* translators: %s provider */
			$html  .= '<a class="tlders-btn" href="' . esc_url( $provider['visit_url'] ) . '" target="_blank" rel="' . ( $is_aff ? 'sponsored nofollow noopener' : 'noopener' ) . '">' . esc_html( sprintf( __( 'Visit %s', 'tlders-hosting-reviews' ), $provider['name'] ) ) . '</a>';
		}
		if ( $review['reviewed'] ) {
			/* translators: %s date */
			$html .= ' <small>' . esc_html( sprintf( __( 'Reviewed %s', 'tlders-hosting-reviews' ), Format::date( $review['reviewed'] ) ) ) . '</small>';
		}
		return $html . '</footer></section>';
	}

	public function single_content( string $content ): string {
		$pos = (string) $this->setting( 'position' );
		if ( 'off' === $pos || ! is_singular( Review::HOST_CPT ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$provider = Provider::get( get_the_ID() );
		$review   = $provider ? Review::get( $provider['id'], $this->criteria() ) : null;
		if ( ! $review ) {
			return $content;
		}
		$this->enqueue_assets();
		$card = '<div class="tlders-tool">' . $this->scorecard( $provider, $review ) . '</div>';
		return 'top' === $pos ? $card . $content : $content . $card;
	}

	public function print_schema(): void {
		if ( ! $this->setting( 'schema' ) || ! is_singular( Review::HOST_CPT ) ) {
			return;
		}
		$provider = Provider::get( get_queried_object_id() );
		$review   = $provider ? Review::get( $provider['id'], $this->criteria() ) : null;
		if ( $review && null !== $review['overall'] ) {
			echo '<script type="application/ld+json">' . wp_json_encode( apply_filters( 'tlders_review_schema', Review::schema( $provider, $review ), $provider, $review ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . "</script>\n";
		}
	}

	public function shortcode_review( $atts ): string {
		$atts     = shortcode_atts( array( 'provider' => '' ), $atts, 'tlders_review' );
		$provider = $atts['provider'] ? Provider::find( $atts['provider'] ) : ( is_singular( Review::HOST_CPT ) ? Provider::get( get_the_ID() ) : null );
		$review   = $provider ? Review::get( $provider['id'], $this->criteria() ) : null;
		if ( ! $review ) {
			return '';
		}
		$this->enqueue_assets();
		return '<div class="tlders-tool">' . $this->scorecard( $provider, $review ) . '</div>';
	}

	/** Ranked "best hosts" table by overall score. */
	public function shortcode_table( $atts ): string {
		$atts = shortcode_atts( array( 'type' => '', 'limit' => 10 ), $atts, 'tlders_review_table' );
		$rows = array();
		foreach ( Provider::query( array( 'type' => $atts['type'], 'limit' => 100 ) ) as $p ) {
			$r = Review::get( $p['id'], $this->criteria() );
			if ( $r && null !== $r['overall'] ) {
				$rows[] = array( $p, $r );
			}
		}
		if ( ! $rows ) {
			return '';
		}
		usort( $rows, static fn( $a, $b ) => $b[1]['overall'] <=> $a[1]['overall'] ?: strcmp( $a[0]['name'], $b[0]['name'] ) );
		$this->enqueue_assets();
		$html = '<div class="tlders-tool"><ol class="tlders-review-rank">';
		foreach ( array_slice( $rows, 0, max( 1, (int) $atts['limit'] ) ) as [ $p, $r ] ) {
			$is_aff = '' !== (string) get_post_meta( $p['id'], Provider::META_PREFIX . 'affiliate_url', true );
			$html  .= '<li class="tlders-review-rank__item"><span class="tlders-review-rank__score">' . esc_html( number_format_i18n( $r['overall'], 1 ) ) . '</span>'
				. '<div class="tlders-review-rank__body"><a class="tlders-review-rank__name" href="' . esc_url( $p['url'] ) . '">' . esc_html( $p['name'] ) . '</a>'
				. ( $r['best_for'] ? '<span class="tlders-review-rank__best">' . esc_html( $r['best_for'] ) . '</span>' : '' ) . '</div>'
				. ( $p['visit_url'] ? '<a class="tlders-btn" href="' . esc_url( $p['visit_url'] ) . '" target="_blank" rel="' . ( $is_aff ? 'sponsored nofollow noopener' : 'noopener' ) . '">' . esc_html__( 'Visit', 'tlders-hosting-reviews' ) . '</a>' : '' )
				. '</li>';
		}
		return $html . '</ol></div>';
	}

	/* -------------------------------------------------------- Visitor ratings */

	private function ratings_on(): bool {
		return (bool) $this->setting( 'user_ratings' ) && is_singular( Review::HOST_CPT );
	}

	public function rating_field(): void {
		if ( ! $this->ratings_on() ) {
			return;
		}
		echo '<fieldset class="tlders-rate"><legend>' . esc_html__( 'Your rating', 'tlders-hosting-reviews' ) . '</legend>';
		for ( $i = 5; $i >= 1; $i-- ) {
			/* translators: %d stars */
			printf( '<input type="radio" id="tlders-rate-%1$d" name="tlders_rating" value="%1$d" required><label for="tlders-rate-%1$d" title="%2$s">★</label>', (int) $i, esc_attr( sprintf( _n( '%d star', '%d stars', $i, 'tlders-hosting-reviews' ), $i ) ) );
		}
		echo '</fieldset>';
		do_action( 'tlders_review_rating_field' );
	}

	public function require_rating( array $data ): array {
		if ( $this->setting( 'user_ratings' ) && Review::HOST_CPT === get_post_type( (int) $data['comment_post_ID'] ) && in_array( $data['comment_type'] ?? '', array( '', 'comment' ), true ) && empty( $data['comment_parent'] ) ) {
			$r = isset( $_POST['tlders_rating'] ) ? absint( $_POST['tlders_rating'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- core comment form.
			if ( $r < 1 || $r > 5 ) {
				wp_die( esc_html__( 'Please choose a star rating before posting your review.', 'tlders-hosting-reviews' ), '', array( 'response' => 400, 'back_link' => true ) );
			}
		}
		return $data;
	}

	public function save_rating( int $comment_id ): void {
		$comment = get_comment( $comment_id );
		$r       = isset( $_POST['tlders_rating'] ) ? absint( $_POST['tlders_rating'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- core comment form.
		if ( $comment && Review::HOST_CPT === get_post_type( (int) $comment->comment_post_ID ) && $r >= 1 && $r <= 5 && ! $comment->comment_parent ) {
			update_comment_meta( $comment_id, 'tlders_rating', $r );
			do_action( 'tlders_review_rating_saved', $comment_id, (int) $comment->comment_post_ID );
		}
	}

	public function comment_stars( string $text, $comment = null ): string {
		if ( ! $comment || is_admin() ) {
			return $text;
		}
		$r = (int) get_comment_meta( (int) $comment->comment_ID, 'tlders_rating', true );
		return $r ? '<p class="tlders-comment-rating">' . Format::stars( $r ) . '</p>' . $text : $text;
	}

	protected function render_settings_extra(): void {
		/** TLDers Pro adds its tools for this plugin here. */
		do_action( 'tlders_reviews_settings_extra', $this );
		foreach ( array_keys( $this->pro_features() ) as $id ) {
			if ( ! Features::can_use( $id ) ) {
				echo Features::locked( $id ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in locked().
			}
		}
	}
}
