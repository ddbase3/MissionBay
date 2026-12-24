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
use Base3\CoreFoundation\Api\IBase;

/**
 * Class-map-discoverable specialization of the existing retrieval definition.
 *
 * A collection explicitly selects one implementation by its technical name.
 * Domain schema, validation and projection are delegated to that implementation
 * by the single IRetrievalCollectionDefinition service. Its dense representation
 * receives the configured embedding dimension at that boundary; any dense size
 * declared in the specialization is not an independent configuration value.
 * Specializations must not override the global DI service.
 */
interface IRetrievalCollectionSchema extends IRetrievalCollectionDefinition, IBase {}
