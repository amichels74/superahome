<?php
declare(strict_types=1);

/**
 * Contrato que cada marca de hub (Tuya, SmartThings, Aqara, eWeLink...) implementa.
 * A dashboard e o app só conhecem este formato, nunca a API de uma marca específica.
 *
 * Tipos de dispositivo padronizados: light, switch, sensor, lock, cover, climate.
 * Comandos padronizados: ['action' => 'turn_on'|'turn_off'|'toggle'|'set_brightness', 'value' => ...]
 */
interface Connector
{
    /** Identificador interno da marca (ex.: "tuya"). */
    public function provider(): string;

    /** Nome exibido para o cliente. */
    public function label(): string;

    /**
     * Busca os dispositivos na nuvem do fabricante.
     * @return list<array{id:string,name:string,type:string,room:?string,state:array,online:bool}>
     */
    public function listDevices(array $connection): array;

    /**
     * Envia um comando e devolve o novo estado do dispositivo.
     * @return array<string,mixed>
     */
    public function sendCommand(array $connection, array $device, array $command): array;
}
