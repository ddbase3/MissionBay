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

namespace Base3\MissionBay\Test\Resource;

use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\AssistantFoundation\Api\IAgentContextContributor;
use Base3\CoreFoundation\Api\ISchemaProvider;
use Base3\MissionBay\Api\IAgentConfigValueResolver;
use Base3\MissionBay\Resource\AgentContext\Text\StaticTextContextAgentResource;
use PHPUnit\Framework\TestCase;

final class StaticTextContextAgentResourceTestDouble1 implements IAgentConfigValueResolver {
			/**
			 * @param array<string,mixed> $map
			 */
			public function __construct(private readonly array $map) {}

			public function resolveValue(array|string|int|float|bool|null $config): mixed {
				$key = is_array($config) ? (string)json_encode($config) : (string)$config;

				return array_key_exists($key, $this->map) ? $this->map[$key] : $config;
			}
		}
