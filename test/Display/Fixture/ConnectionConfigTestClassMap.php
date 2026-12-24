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


namespace Base3\MissionBay\Test\Display\Fixture;

use Base3\CoreFoundation\Api\IClassMap;

/**
 * Small class-map fixture for the real connection and config-value resolvers.
 */
final class ConnectionConfigTestClassMap implements IClassMap {

	public function __construct(private array $instances) {}

	public function instantiate(string $class) { return null; }
	public function instantiateWith(string $class, array $arguments = []) { return null; }
	public function generate($regenerate = false): void {}
	public function getInterfaces(): array { throw new \LogicException('Interface discovery is not part of this fixture'); }

	public function getClassesByInterface(string $interface): array { throw new \LogicException('Implementation discovery is not part of this fixture'); }

	public function getApps() { return []; }
	public function &getInstances(array $criteria = []) { $result = []; return $result; }
	public function &getInstancesByInterface($interface) { $result = $this->instances[$interface] ?? []; return $result; }
	public function &getInstancesByAppInterface($app, $interface, $retry = false) { $result = []; return $result; }
	public function &getInstanceByAppName($app, $name, $retry = false) { $result = null; return $result; }
	public function getClassByInterfaceName(string $interface, string $name): ?string { return null; }
	public function &getInstanceByInterfaceName($interface, $name, $retry = false) { $result = null; return $result; }
	public function &getInstanceByAppInterfaceName($app, $interface, $name, $retry = false) { $result = null; return $result; }
	public function getPlugins() { return []; }
}
