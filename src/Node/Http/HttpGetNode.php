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

namespace Base3\MissionBay\Node\Http;

use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\MissionBay\Agent\AgentNodePort;
use Base3\MissionBay\Node\AbstractAgentNode;

class HttpGetNode extends AbstractAgentNode {

	public static function getName(): string {
		return 'httpgetnode';
	}

	public function getInputDefinitions(): array {
		return [
			new AgentNodePort(
				name: 'url',
				description: 'The full URL to fetch using HTTP GET.',
				type: 'string',
				required: true
			),
			new AgentNodePort(
				name: 'active',
				description: 'Whether to run this node',
				type: 'bool',
				default: true,
				required: false
			)
		];
	}

	public function getOutputDefinitions(): array {
		return [
			new AgentNodePort(
				name: 'body',
				description: 'The raw response body from the HTTP request.',
				type: 'string',
				required: false
			),
			new AgentNodePort(
				name: 'error',
				description: 'Error message if the request failed or the URL was invalid.',
				type: 'string',
				required: false
			)
		];
	}

	public function execute(array $inputs, array $resources, IAgentContext $context): array {
		$url = $inputs['url'] ?? null;

		if (!$url || !filter_var($url, FILTER_VALIDATE_URL)) {
			return ['error' => $this->error('Invalid or missing URL')];
		}

		$response = @file_get_contents($url);

		if ($response === false) {
			return ['error' => $this->error("Failed to fetch URL: $url")];
		}

		return ['body' => $response];
	}

	public function getDescription(): string {
		return 'Performs a simple HTTP GET request to the specified URL and returns the response body. Useful for retrieving external JSON, HTML, or text content in a flow.';
	}
}

