<?php
declare(strict_types=1);

/** Read-only Voltronic PI01 queries. No APC UPS-Link or control commands. */
final class IPSUSVProtocol
{
    public const COMMANDS = ['QPI', 'QGS', 'QMOD', 'QBV'];

    public static function request(string $command): string
    {
        if (!in_array($command, self::COMMANDS, true)) {
            throw new InvalidArgumentException('Nur freigegebene Leseabfragen sind erlaubt.');
        }
        return $command . "\r";
    }

    private static function number(string $value, float $min, float $max): float
    {
        if (!preg_match('/^\d+(?:\.\d+)?$/D', $value)) {
            throw new UnexpectedValueException('Fehlender oder ungueltiger Zahlenwert.');
        }
        $number = (float)$value;
        if (!is_finite($number) || $number < $min || $number > $max) {
            throw new UnexpectedValueException('Messwert ausserhalb des gueltigen Bereichs.');
        }
        return $number;
    }

    public static function parse(string $command, string $frame): array
    {
        if (!in_array($command, self::COMMANDS, true)) {
            throw new InvalidArgumentException('Unbekannte Abfrage.');
        }
        $frame = rtrim($frame, "\r\n");
        if ($frame === '(NAK') throw new UnexpectedValueException($command . ' wird nicht unterstuetzt.');
        if ($command === 'QPI') {
            if ($frame !== '(PI01') {
                throw new UnexpectedValueException('Erwartet PI01; anderes Protokoll nicht freigegeben.');
            }
            return ['Protocol' => 'PI01'];
        }
        if ($command === 'QMOD') {
            if (!preg_match('/^\(([PSYLBTFECD])$/D', $frame, $match)) {
                throw new UnexpectedValueException('Unbekannter Betriebsmodus.');
            }
            return ['Mode' => $match[1]];
        }
        if ($command === 'QGS') {
            // Eleven fixed-width fields followed by the twelve status bits.
            if (strlen($frame) !== 75 || $frame[0] !== '(') {
                throw new UnexpectedValueException('Unerwartetes QGS-Format.');
            }
            foreach ([6, 11, 17, 22, 28, 32, 38, 44, 50, 56, 62] as $position) {
                if ($frame[$position] !== ' ') throw new UnexpectedValueException('QGS-Feldgrenzen ungueltig.');
            }
            $bits = substr($frame, 63, 12);
            if (!preg_match('/^[01]{12}$/D', $bits)) {
                throw new UnexpectedValueException('QGS-Statusbits ungueltig.');
            }
            $result = [
                'InputVoltage' => self::number(substr($frame, 1, 5), 0, 400),
                'InputFrequency' => self::number(substr($frame, 7, 4), 0, 100),
                'OutputVoltage' => self::number(substr($frame, 12, 5), 0, 400),
                'OutputFrequency' => self::number(substr($frame, 18, 4), 0, 100),
                'OutputCurrent' => self::number(substr($frame, 23, 5), 0, 100),
                'LoadPercent' => self::number(substr($frame, 29, 3), 0, 200),
                'UtilityFail' => $bits[2] === '1',
                'BatteryLow' => $bits[3] === '1',
                'Bypass' => $bits[4] === '1',
                'FaultActive' => $bits[5] === '1',
                'TestActive' => $bits[7] === '1',
                'ShutdownActive' => $bits[8] === '1',
            ];
            // Optional/sentinel fields are never converted to an invented zero.
            $temperature = substr($frame, 57, 5);
            if (preg_match('/^\d{3}\.\d$/D', $temperature)) {
                $result['Temperature'] = self::number($temperature, 0, 150);
            }
            $result['OutputVA'] = round($result['OutputVoltage'] * $result['OutputCurrent'], 1);
            return $result;
        }
        if (!preg_match('/^\((\d{3}\.\d) (\d{2}) (\d{2}) (\d{3}) (\d+(?:\.\d+)?)$/D', $frame, $match)) {
            throw new UnexpectedValueException('Unerwartetes QBV-Format.');
        }
        return [
            'BatteryVoltageReported' => self::number($match[1], 0, 999),
            'BatteryCountConfigured' => (int)$match[2],
            'BatteryStringsConfigured' => (int)$match[3],
            'BatteryCharge' => self::number($match[4], 0, 100),
            // QBV reports minutes; no multiplication by the manually entered Ah.
            'RuntimeMinutes' => self::number($match[5], 0, 366 * 24 * 60),
        ];
    }

    public static function summarize(array $values): array
    {
        $mode = $values['Mode'];
        $values['OnBattery'] = $mode === 'B' || $values['UtilityFail'];
        $values['Bypass'] = $mode === 'Y' || $values['Bypass'];
        $values['FaultActive'] = $mode === 'F' || $values['FaultActive'];
        $values['ShutdownActive'] = $mode === 'D' || $values['ShutdownActive'];
        $values['StatusText'] = match (true) {
            $values['FaultActive'] => 'Stoerung',
            $values['ShutdownActive'] => 'Abschaltung laeuft',
            $values['BatteryLow'] => 'Batterie schwach',
            $values['TestActive'] || $mode === 'T' => 'Batterietest',
            $values['OnBattery'] => 'Akkubetrieb',
            $values['Bypass'] => 'Bypass',
            $mode === 'S' => 'Standby',
            $mode === 'L' => 'Netzbetrieb',
            $mode === 'E' => 'ECO-Betrieb',
            $mode === 'C' => 'Frequenzumrichterbetrieb',
            default => 'Startvorgang',
        };
        return $values;
    }
}
