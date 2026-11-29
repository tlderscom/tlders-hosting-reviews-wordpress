<?php
namespace TLDers\HostingReviews;

defined( 'ABSPATH' ) || exit;

/**
 * Review scorecard data stored on TLDers Hosting Affiliates provider posts.
 */
final class Review {

	public const HOST_CPT = 'tlders_host';
	public const PREFIX   = '_tlders_rev_';

	/** @return array<string, string> key => label, from the settings text (one per line). */
	public static function criteria( string $setting ): array {
		$out = array();
		foreach ( preg_split( '/\R/', $setting ) as $line ) {
			$label = trim( sanitize_text_field( $line ) );
			if ( '' !== $label ) {
				// "Uptime & reliability" -> "uptime_reliability" (one underscore per run of other characters).
				$out[ trim( (string) preg_replace( '/[^a-z0-9]+/', '_', strtolower( remove_accents( $label ) ) ), '_' ) ] = $label;
			}
		}
		return array_slice( $out, 0, 12, true );
	}

	public static function get( int $provider_id, array $criteria ): ?array {
		$scores = get_post_meta( $provider_id, self::PREFIX . 'scores', true );
		$scores = is_array( $scores ) ? $scores : array();
		$used   = array();
		foreach ( $criteria as $key => $label ) {
			if ( isset( $scores[ $key ] ) && '' !== $scores[ $key ] ) {
				$used[ $key ] = array( 'label' => $label, 'score' => (float) $scores[ $key ] );
			}
		}
		$pros    = self::lines( (string) get_post_meta( $provider_id, self::PREFIX . 'pros', true ) );
		$cons    = self::lines( (string) get_post_meta( $provider_id, self::PREFIX . 'cons', true ) );
		$verdict = (string) get_post_meta( $provider_id, self::PREFIX . 'verdict', true );
		if ( ! $used && ! $pros && ! $cons && '' === $verdict ) {
			return null;
		}
		return apply_filters(
			'tlders_review_data',
			array(
			'scores'   => $used,
			'overall'  => self::overall( $used ),
			'pros'     => $pros,
			'cons'     => $cons,
			'verdict'  => $verdict,
			'best_for' => (string) get_post_meta( $provider_id, self::PREFIX . 'best_for', true ),
			'reviewed' => (string) get_post_meta( $provider_id, self::PREFIX . 'reviewed', true ),
			'users'    => self::user_rating( $provider_id ),
			),
			$provider_id
		);
	}

	public static function lines( string $text ): array {
		return array_values( array_filter( array_map( 'trim', preg_split( '/\R/', $text ) ) ) );
	}

	/** Average of the criterion scores (0–10), one decimal. */
	public static function overall( array $scores ): ?float {
		if ( ! $scores ) {
			return null;
		}
		$sum = array_sum( array_column( $scores, 'score' ) );
		return round( $sum / count( $scores ), 1 );
	}

	public static function label( float $score ): string {
		return match ( true ) {
			$score >= 9 => __( 'Excellent', 'tlders-hosting-reviews' ),
			$score >= 8 => __( 'Very good', 'tlders-hosting-reviews' ),
			$score >= 7 => __( 'Good', 'tlders-hosting-reviews' ),
			$score >= 5 => __( 'Fair', 'tlders-hosting-reviews' ),
			default     => __( 'Poor', 'tlders-hosting-reviews' ),
		};
	}

	/** Visitor ratings left with approved comments: [ average (1–5), count ]. */
	public static function user_rating( int $provider_id ): array {
		$comments = get_comments( array( 'post_id' => $provider_id, 'status' => 'approve', 'meta_key' => 'tlders_rating', 'fields' => 'ids', 'number' => 1000 ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		$values   = array();
		foreach ( $comments as $cid ) {
			$r = (int) get_comment_meta( $cid, 'tlders_rating', true );
			if ( $r >= 1 && $r <= 5 ) {
				$values[] = $r;
			}
		}
		return array( 'average' => $values ? round( array_sum( $values ) / count( $values ), 1 ) : null, 'count' => count( $values ) );
	}

	/** schema.org Review for the provider (editorial review by the site). */
	public static function schema( array $provider, array $review ): array {
		$data = array(
			'@context'     => 'https://schema.org',
			'@type'        => 'Review',
			'itemReviewed' => array_filter(
				array(
					'@type' => 'Organization',
					'name'  => $provider['name'],
					'url'   => $provider['website'] ?: $provider['url'],
					'logo'  => $provider['logo'] ?: null,
				)
			),
			'author'       => array( '@type' => 'Organization', 'name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), 'url' => home_url( '/' ) ),
			'url'          => $provider['url'],
		);
		if ( null !== $review['overall'] ) {
			$data['reviewRating'] = array( '@type' => 'Rating', 'ratingValue' => $review['overall'], 'bestRating' => 10, 'worstRating' => 0 );
		}
		if ( $review['reviewed'] ) {
			$data['datePublished'] = $review['reviewed'];
		}
		if ( $review['verdict'] ) {
			$data['reviewBody'] = wp_strip_all_tags( $review['verdict'] );
		}
		foreach ( array( 'positiveNotes' => 'pros', 'negativeNotes' => 'cons' ) as $prop => $key ) {
			if ( $review[ $key ] ) {
				$data[ $prop ] = array(
					'@type'           => 'ItemList',
					'itemListElement' => array_map( static fn( $text, $i ) => array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => $text ), $review[ $key ], array_keys( $review[ $key ] ) ),
				);
			}
		}
		return $data;
	}
}
