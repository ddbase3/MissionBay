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

namespace Base3\MissionBay\Resource;

use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\MissionBay\Api\IAgentResource;
use Base3\MissionBay\Agent\AgentNodeDock;

/**
 * Abstract base class for agent resources.
 *
 * Provides default implementation for ID handling, configuration,
 * and optional dock definitions. Subclasses must define their name
 * and human-readable description.
 */
abstract class AbstractAgentResource implements IAgentResource {

	protected string $id;
	protected array $config = [];

	public function __construct(?string $id = null) {
		$this->id = $id ?? uniqid('resource_', true);
	}

	public function id(): string {
		return $this->id;
	}

	public function getId(): string {
		return $this->id;
	}

	public function setId(string $id): void {
		$this->id = $id;
	}

	public function getConfig(): array {
		return $this->config;
	}

	public function setConfig(array $config): void {
		$this->config = $config;
	}

	/**
	 * Default implementation returns no docks.
	 * Override in concrete resource if needed.
	 *
	 * @return AgentNodeDock[]
	 */
	public function getDockDefinitions(): array {
		return [];
	}

	/**
	 * Default initialization for docked resources and context.
	 * Concrete resources can override this to pull their dependencies.
	 *
	 * @param array<string, IAgentResource[]> $resources Docked resources by dock name
	 * @param IAgentContext $context Flow-wide context
	 */
	public function init(array $resources, IAgentContext $context): void {
		// no-op by default
	}

	/**
	 * Returns the internal technical name of the resource type.
	 * This is used to map flow JSON to PHP classes.
	 *
	 * @return string e.g. "loggerresource"
	 */
	abstract public static function getName(): string;

	/**
	 * Returns a human-readable description of the resource.
	 *
	 * @return string
	 */
	abstract public function getDescription(): string;
}

