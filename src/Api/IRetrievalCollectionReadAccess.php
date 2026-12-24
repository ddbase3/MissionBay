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

namespace Base3\MissionBay\Api;

use Base3\AssistantFoundation\Api\IRetrievalCollectionDefinition;

/**
 * Read access of a retrieval collection, resolved by its existing definition.
 *
 * A protected domain schema implements this contract in addition to its schema
 * contract. The active collection definition delegates to that same schema.
 * Read restrictions are never an optional agent dock or an indexing criterion.
 * The retrieval backend must apply the prefilter as an independent AND clause
 * and check current native authorization before projecting or returning points.
 * The resolver delegates without additional restrictions for schemas that do
 * not implement this capability; their existing retrieval filters remain in
 * force. Lifecycle operations (upsert, existence checks and deletion) are
 * unaffected.
 */
interface IRetrievalCollectionReadAccess extends IRetrievalCollectionDefinition {

	/**
	 * Return the mandatory structured filter for the current trusted host actor.
	 * Null means no additional backend prefilter, not a grant of read access.
	 * A native authorization lookup failure must never broaden the prefilter.
	 * @param string $collectionKey Exact configured logical collection key.
	 * @return array<string,mixed>|null Backend-neutral retrieval filter.
	 * @throws \Throwable If the collection or current actor cannot be resolved.
	 * @sideEffect Reads native identity and authorization, never writes data.
	 */
	public function getReadFilter(string $collectionKey): ?array;

	/**
	 * Authorize a bounded batch of raw candidate payloads for the current actor.
	 * Return only input keys with explicit native read permission. Unknown,
	 * malformed, deleted, denied or indeterminate resources must be omitted.
	 * Duplicate chunks may share one native decision; do not cache decisions
	 * across invocations. Return an empty list for an empty input.
	 * @param string $collectionKey Exact configured logical collection key.
	 * @param array<int|string,array<string,mixed>> $payloads Raw payloads keyed by candidate.
	 * @return list<int|string> Allowed input keys in input order.
	 * @throws \Throwable On failed collection or authorization resolution.
	 * @sideEffect Read-only native authorization, no source or index mutations.
	 */
	public function getReadablePayloadKeys(string $collectionKey, array $payloads): array;
}
