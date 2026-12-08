<?php
/**
 * The integration layer that actually fuses the two feature areas.
 *
 * A discount rule can reference a timer campaign (`_ubwc_linked_timer_id`).
 * The discount then lives exactly as long as that countdown — see
 * UBWC_Discount_Rule::is_within_schedule() — and the timer shows shoppers what
 * the countdown is protecting ("20% off while the timer runs").
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Discount_Timer_Link {

	public function hooks() {
		add_filter( 'ubwc_timer_footer_content', array( $this, 'append_discount_note' ), 10, 2 );
	}

	/**
	 * Published, enabled rules that reference a timer.
	 *
	 * Filtered from the request's cached rule list rather than a meta query, so a
	 * page showing several timers costs no extra queries.
	 *
	 * @param int  $timer_id
	 * @param bool $include_disabled Include disabled and draft rules (admin screens).
	 * @return UBWC_Discount_Rule[]
	 */
	public static function rules_linked_to_timer( $timer_id, $include_disabled = false ) {
		$timer_id = (int) $timer_id;
		if ( $timer_id <= 0 ) {
			return array();
		}

		if ( ! $include_disabled ) {
			return array_values(
				array_filter(
					UBWC_Discount_Rule::query_active(),
					static function ( $rule ) use ( $timer_id ) {
						return (int) $rule->get( 'linked_timer_id' ) === $timer_id;
					}
				)
			);
		}

		$query = new WP_Query(
			array(
				'post_type'      => UBWC_CPT_DISCOUNT,
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page' => 50,
				'no_found_rows'  => true,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin screen only; plugin-owned meta key on a small post type.
				'meta_query'     => array(
					array(
						'key'   => '_ubwc_linked_timer_id',
						'value' => $timer_id,
					),
				),
			)
		);

		$rules = array();
		foreach ( $query->posts as $rule_id ) {
			try {
				$rules[] = new UBWC_Discount_Rule( (int) $rule_id );
			} catch ( Exception $e ) {
				continue;
			}
		}
		return $rules;
	}

	/**
	 * Append "20% off while the timer runs" inside the timer.
	 *
	 * @param string              $content  Existing footer content.
	 * @param UBWC_Timer_Campaign $campaign The campaign being rendered.
	 * @return string
	 */
	public function append_discount_note( $content, $campaign ) {
		if ( $campaign->is_expired() ) {
			return $content;
		}
		$rules = self::rules_linked_to_timer( $campaign->id );
		if ( empty( $rules ) ) {
			return $content;
		}

		$labels = array();
		foreach ( $rules as $rule ) {
			if ( ! $rule->is_user_allowed() ) {
				continue;
			}
			$summary = $rule->summary();
			if ( '' !== $summary ) {
				$labels[] = $summary;
			}
		}
		if ( empty( $labels ) ) {
			return $content;
		}

		$note = sprintf(
			/* translators: %s: one or more discounts, e.g. "20% off" */
			__( '%s while the timer runs', 'easy-discounts-header-countdown' ),
			implode( ' · ', array_unique( $labels ) )
		);

		return $content . '<p class="ubwc-timer__offer-note">' . esc_html( $note ) . '</p>';
	}
}
