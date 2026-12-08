<?php
declare(strict_types=1);

/**
 * Hub de demonstração: simula dispositivos para testar a dashboard
 * antes de integrar uma marca real.
 */
final class DemoConnector implements Connector
{
    public function provider(): string
    {
        return 'demo';
    }

    public function label(): string
    {
        return 'Demonstração';
    }

    public function listDevices(array $connection): array
    {
        return [
            ['id' => 'demo-luz-sala',    'name' => 'Luz da sala',       'type' => 'light',  'room' => 'Sala',    'state' => ['on' => true,  'brightness' => 80], 'online' => true],
            ['id' => 'demo-abajur',      'name' => 'Abajur',            'type' => 'light',  'room' => 'Sala',    'state' => ['on' => false, 'brightness' => 40], 'online' => true],
            ['id' => 'demo-tomada-tv',   'name' => 'Tomada da TV',      'type' => 'switch', 'room' => 'Sala',    'state' => ['on' => true,  'power_w' => 92],    'online' => true],
            ['id' => 'demo-luz-cozinha', 'name' => 'Luz da cozinha',    'type' => 'light',  'room' => 'Cozinha', 'state' => ['on' => false, 'brightness' => 100], 'online' => true],
            ['id' => 'demo-porta',       'name' => 'Sensor da porta',   'type' => 'sensor', 'room' => 'Entrada', 'state' => ['contact' => 'closed'],            'online' => true],
            ['id' => 'demo-temp',        'name' => 'Temperatura',       'type' => 'sensor', 'room' => 'Quarto',  'state' => ['temperature' => 23.5, 'humidity' => 58], 'online' => true],
            ['id' => 'demo-luz-quarto',  'name' => 'Luz do quarto',     'type' => 'light',  'room' => 'Quarto',  'state' => ['on' => false, 'brightness' => 60], 'online' => false],
        ];
    }

    public function sendCommand(array $connection, array $device, array $command): array
    {
        $state = $device['state'];
        switch ($command['action'] ?? '') {
            case 'turn_on':
                $state['on'] = true;
                break;
            case 'turn_off':
                $state['on'] = false;
                break;
            case 'toggle':
                $state['on'] = empty($state['on']);
                break;
            case 'set_brightness':
                $state['brightness'] = max(1, min(100, (int) ($command['value'] ?? 100)));
                $state['on'] = true;
                break;
            default:
                throw new InvalidArgumentException('Comando não suportado.');
        }
        if ($device['type'] === 'switch' && isset($state['power_w'])) {
            $state['power_w'] = $state['on'] ? 92 : 0;
        }
        return $state;
    }
}
