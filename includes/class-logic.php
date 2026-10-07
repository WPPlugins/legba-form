<?php
/**
 * Conditional logic: show/hide fields (and route emails) from the answers. Pure: the same
 * rules run in the browser (front.js) and on the server, so hidden fields are never required
 * and never stored.
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Logic.
 */
class Logic {

	/**
	 * Cleans a logic block: {enabled, action, match, rules: [{field, op, value}]}.
	 *
	 * @param array $l Raw.
	 * @return array
	 */
	public static function clean( array $l ) {
		$rules = array();
		foreach ( isset( $l['rules'] ) && is_array( $l['rules'] ) ? array_slice( $l['rules'], 0, 20 ) : array() as $r ) {
			if ( ! is_array( $r ) || empty( $r['field'] ) ) {
				continue;
			}
			$op      = isset( $r['op'] ) && in_array( $r['op'], Fields::operators(), true ) ? $r['op'] : 'is';
			$rules[] = array(
				'field' => substr( preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $r['field'] ) ), 0, 40 ),
				'op'    => $op,
				'value' => isset( $r['value'] ) && is_scalar( $r['value'] ) ? mb_substr( sanitize_text_field( (string) $r['value'] ), 0, 200 ) : '',
			);
		}
		return array(
			'enabled' => ! empty( $l['enabled'] ) && $rules,
			'action'  => isset( $l['action'] ) && 'hide' === $l['action'] ? 'hide' : 'show',
			'match'   => isset( $l['match'] ) && 'any' === $l['match'] ? 'any' : 'all',
			'rules'   => $rules,
		);
	}

	/**
	 * Whether one rule matches. Values are compared as trimmed, case-insensitive text;
	 * lists (checkboxes) match when one item matches.
	 *
	 * @param array $rule   Rule.
	 * @param mixed $actual Answer.
	 * @return bool
	 */
	public static function rule_matches( array $rule, $actual ) {
		$items = is_array( $actual ) ? array_values( array_filter( $actual, 'is_scalar' ) ) : ( '' === (string) $actual ? array() : array( (string) $actual ) );
		$items = array_map(
			static function ( $s ) {
				return mb_strtolower( trim( (string) $s ) );
			},
			$items
		);
		$want  = mb_strtolower( trim( (string) $rule['value'] ) );
		switch ( $rule['op'] ) {
			case 'empty':
				return ! $items;
			case 'not_empty':
				return (bool) $items;
			case 'is':
				return in_array( $want, $items, true );
			case 'is_not':
				return ! in_array( $want, $items, true );
			case 'contains':
				foreach ( $items as $i ) {
					if ( '' !== $want && false !== mb_strpos( $i, $want ) ) {
						return true;
					}
				}
				return false;
			case 'not_contains':
				foreach ( $items as $i ) {
					if ( '' !== $want && false !== mb_strpos( $i, $want ) ) {
						return false;
					}
				}
				return true;
			case 'starts':
				foreach ( $items as $i ) {
					if ( '' !== $want && 0 === mb_strpos( $i, $want ) ) {
						return true;
					}
				}
				return false;
			case 'ends':
				foreach ( $items as $i ) {
					if ( '' !== $want && mb_substr( $i, -mb_strlen( $want ) ) === $want ) {
						return true;
					}
				}
				return false;
			case 'gt':
			case 'lt':
				if ( ! $items || ! is_numeric( str_replace( ',', '.', $items[0] ) ) || ! is_numeric( str_replace( ',', '.', $want ) ) ) {
					return false;
				}
				$a = (float) str_replace( ',', '.', $items[0] );
				$b = (float) str_replace( ',', '.', $want );
				return 'gt' === $rule['op'] ? $a > $b : $a < $b;
		}
		return false;
	}

	/**
	 * Whether a logic block's conditions are met.
	 *
	 * @param array $logic  Logic.
	 * @param array $values Answers keyed by field id.
	 * @return bool
	 */
	public static function conditions_met( array $logic, array $values ) {
		if ( empty( $logic['enabled'] ) ) {
			return true;
		}
		$any = 'any' === $logic['match'];
		foreach ( $logic['rules'] as $rule ) {
			$ok = self::rule_matches( $rule, isset( $values[ $rule['field'] ] ) ? $values[ $rule['field'] ] : '' );
			if ( $any && $ok ) {
				return true;
			}
			if ( ! $any && ! $ok ) {
				return false;
			}
		}
		return ! $any;
	}

	/**
	 * Whether a field is visible.
	 *
	 * @param array $logic  Field logic.
	 * @param array $values Answers keyed by field id.
	 * @return bool
	 */
	public static function visible( array $logic, array $values ) {
		if ( empty( $logic['enabled'] ) ) {
			return true;
		}
		$met = self::conditions_met( $logic, $values );
		return 'hide' === $logic['action'] ? ! $met : $met;
	}

	/**
	 * Ids of the visible fields. A field whose condition depends on a hidden field
	 * sees that field as empty (cascading), and fields in a hidden page are hidden.
	 *
	 * @param array $fields Fields.
	 * @param array $values Answers keyed by field id.
	 * @return string[]
	 */
	public static function visible_ids( array $fields, array $values ) {
		$visible = array();
		$page_on = true;
		foreach ( $fields as $f ) {
			if ( 'page' === $f['type'] ) {
				$page_on = self::visible( $f['logic'], $values );
				continue;
			}
			if ( $page_on && self::visible( $f['logic'], $values ) ) {
				$visible[] = $f['id'];
			} else {
				$values[ $f['id'] ] = '';
			}
		}
		return $visible;
	}
}
