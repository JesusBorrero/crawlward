<?php
/**
 * Bots and companies as the screens show them.
 *
 * @package Crawlward
 */

namespace Crawlward\Rest;

use Crawlward\Policy\Evaluator;
use Crawlward\Policy\Policy;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the installed registry index, which may be missing or damaged. Pure.
 */
class Catalog {

	/**
	 * Bot id => description.
	 *
	 * @var array<string,array>
	 */
	private $bots = array();

	/**
	 * Operator id => name.
	 *
	 * @var array<string,string>
	 */
	private $operators = array();

	/**
	 * Valid policy.
	 *
	 * @var array
	 */
	private $policy;

	/**
	 * Reads the index.
	 *
	 * @param mixed $index  Registry index (crawlward_registry_index).
	 * @param array $policy Valid policy the rules shown come from.
	 */
	public function __construct( $index, array $policy ) {
		$this->policy = $policy;
		foreach ( isset( $index['operators'] ) && is_array( $index['operators'] ) ? $index['operators'] : array() as $id => $operator ) {
			if ( isset( $operator['name'] ) ) {
				$this->operators[ $id ] = (string) $operator['name'];
			}
		}
		foreach ( isset( $index['bots'] ) && is_array( $index['bots'] ) ? $index['bots'] : array() as $id => $bot ) {
			if ( ! isset( $bot['name'], $bot['operator'], $bot['category'] ) ) {
				continue;
			}
			$this->bots[ $id ] = array(
				'id'            => (string) $id,
				'name'          => $bot['name'],
				'operator_id'   => $bot['operator'],
				'operator_name' => $this->operator_name( $bot['operator'] ),
				'category'      => self::category( $bot['category'] ),
				'docs_url'      => isset( $bot['docs_url'] ) ? $bot['docs_url'] : null,
				'robots_only'   => empty( $bot['ua_tokens'] ),
				'verifiable'    => ! empty( $bot['has_ranges'] ),
			);
		}
	}

	/**
	 * Every bot of the registry.
	 *
	 * @return array<string,array> Bot id => id, name, operator_id, operator_name, category, docs_url, robots_only, verifiable.
	 */
	public function bots() {
		return $this->bots;
	}

	/**
	 * Ids with names; a bot the registry does not know goes by its id.
	 *
	 * @param array $ids Bot ids.
	 * @return array[] id, name.
	 */
	public function refs( array $ids ) {
		$out = array();
		foreach ( $ids as $id ) {
			$out[] = array(
				'id'   => (string) $id,
				'name' => isset( $this->bots[ $id ] ) ? $this->bots[ $id ]['name'] : (string) $id,
			);
		}
		return $out;
	}

	/**
	 * What the rules say about a bot. Only takes effect while blocking is on.
	 *
	 * @param string $bot_id   Bot id.
	 * @param string $category Its category.
	 * @return array{action: string, reason: string, override: ?string}
	 */
	public function rule( $bot_id, $category ) {
		$result   = Evaluator::by_rule( $this->policy, $bot_id, $category );
		$override = isset( $this->policy['overrides'][ $bot_id ] ) ? $this->policy['overrides'][ $bot_id ] : null;
		return array(
			'action'   => $result['block'] ? 'block' : 'allow',
			'reason'   => $result['reason'],
			'override' => null === $override || 'block' === $override ? $override : 'allow', // "charge" allows today.
		);
	}

	/**
	 * A company's name, or its id when the registry does not know it.
	 *
	 * @param string $id Operator id.
	 * @return string
	 */
	public function operator_name( $id ) {
		return isset( $this->operators[ $id ] ) ? $this->operators[ $id ] : (string) $id;
	}

	/**
	 * A category the screens know; the rules treat any other as ai_other.
	 *
	 * @param string $category Category.
	 * @return string
	 */
	public static function category( $category ) {
		return in_array( $category, Policy::CATEGORIES, true ) ? $category : 'ai_other';
	}
}
