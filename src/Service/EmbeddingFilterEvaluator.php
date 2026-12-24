<?php declare(strict_types=1);

/***********************************************************************
 * This file is part of MissionBay for BASE3 Framework.
 *
 * MissionBay extends the BASE3 framework with a modular runtime
 * foundation for agent flows, reusable nodes, and dockable resources.
 * It provides declarative execution for AI-driven workflows.
 *
 * Developed by Daniel Dahme
 * Licensed under GPL-3.0-or-later
 * https://www.gnu.org/licenses/gpl-3.0.en.html
 *
 * https://base3.de/v/missionbay
 * https://github.com/ddbase3/MissionBay
 **********************************************************************/

namespace Base3\MissionBay\Service;

use Base3\AssistantFoundation\Api\IEmbeddingFilterCriterion;
use Base3\AssistantFoundation\Dto\EmbeddingSourceReference;
use Base3\CoreFoundation\Api\IClassMap;

/**
 * Resolves configured criteria through the existing ClassMap and evaluates their conjunction.
 */
final class EmbeddingFilterEvaluator {

	public function __construct(private readonly IClassMap $classMap) {}

	/**
	 * @return array<string,IEmbeddingFilterCriterion>
	 */
	public function getCriteria(): array {
		$criteria = [];
		foreach ($this->classMap->getInstancesByInterface(IEmbeddingFilterCriterion::class) as $criterion) {
			if (!$criterion instanceof IEmbeddingFilterCriterion) continue;
			$id = $criterion::getName();
			if (isset($criteria[$id])) throw new \RuntimeException('Duplicate embedding criterion: ' . $id);
			$criteria[$id] = $criterion;
		}
		ksort($criteria, SORT_STRING);
		return $criteria;
	}

	/**
	 * @return list<array{criterion:string,config:array}> Validated settings, with no implicit criteria.
	 */
	public function normalize(array $filters): array {
		if (!array_is_list($filters)) throw new \InvalidArgumentException('Embedding filters must be a list.');
		if ($filters === []) return [];
		$criteria = $this->getCriteria();
		$result = [];
		foreach ($filters as $filter) {
			if (!is_array($filter) || !is_string($filter['criterion'] ?? null) || !is_array($filter['config'] ?? null)) {
				throw new \InvalidArgumentException('Invalid embedding filter configuration.');
			}
			$id = $filter['criterion'];
			if (!isset($criteria[$id])) throw new \InvalidArgumentException('Unknown embedding criterion: ' . $id);
			$result[] = ['criterion' => $id, 'config' => $criteria[$id]->normalizeConfig($filter['config'])];
		}
		return $result;
	}

	/**
	 * Resolve once before scanning. A foreign or unavailable criterion aborts the scan.
	 * @return list<array{criterion:IEmbeddingFilterCriterion,config:array}>
	 */
	public function compile(array $filters, string $sourceSystem): array {
		$filters = $this->normalize($filters);
		if ($filters === []) return [];
		$criteria = $this->getCriteria();
		$compiled = [];
		foreach ($filters as $filter) {
			$id = $filter['criterion'] ?? '';
			$criterion = $criteria[$id] ?? null;
			if (!$criterion || $criterion->getSourceSystem() !== $sourceSystem) {
				throw new \InvalidArgumentException('Embedding criterion unavailable for source system: ' . $id);
			}
			$compiled[] = ['criterion' => $criterion, 'config' => $filter['config']];
		}
		return $compiled;
	}

	/**
	 * Stable inventory selection revision shared by enqueue and the worker.
	 */
	public static function selectionHash(array $config): string {
		return hash('sha256', json_encode($config['filters'] ?? null, JSON_THROW_ON_ERROR));
	}

	/**
	 * A coarse authoritative exclusion is sufficient to skip enumeration of the entire kind.
	 */
	public function acceptsSourceKind(string $kind, array $compiled): bool {
		foreach ($compiled as $filter) {
			if (!$filter['criterion']->acceptsSourceKind($kind, $filter['config'])) return false;
		}
		return true;
	}

	/**
	 * All configured criteria must admit the unit. Empty list admits every eligible unit.
	 */
	public function matches(EmbeddingSourceReference $source, array $compiled): bool {
		foreach ($compiled as $filter) {
			if (!$filter['criterion']->matches($source, $filter['config'])) return false;
		}
		return true;
	}
}
