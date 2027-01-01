<?php
declare(strict_types=1);

require_once __DIR__ . '/libs/Protocol.php';

class USV extends IPSModule
{

    public function GetConfigurationForm()
    {
        require_once dirname(__DIR__) . '/libs/AWFormStandard.php';
        return \AWFormStandard202701::render($this->BuildOriginalConfigurationForm(), dirname(__DIR__) . '/library.json', 'USV', 'IPSUSV');
    }

    /** Explicit UI refresh only; do not apply settings or operate devices. */
    public function RefreshConfigurationForm(): bool
    {
        if (function_exists('IPS_HasChanges') && IPS_HasChanges($this->InstanceID)) {
            echo 'Es gibt offene Einstellungen. Bitte zuerst Übernehmen.';
            return false;
        }
        if (!method_exists($this, 'ReloadForm')) {
            echo 'Formularaktualisierung ist in dieser Symcon-Version nicht verfügbar.';
            return false;
        }
        return $this->ReloadForm() !== false;
    }

    private const MODULE_BUILD = 6;

    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyBoolean('Active', false);
        $this->RegisterPropertyInteger('PollSeconds', 15);
        $this->RegisterPropertyInteger('TimeoutSeconds', 3);
        $this->RegisterPropertyString('Model', 'APC SRVPM1KIL-E');
        $this->RegisterTimer('Poll', 0, 'if (IPS_GetKernelRunlevel() === KR_READY && IPS_InstanceExists($_IPS["TARGET"])) { IPS_RequestAction($_IPS["TARGET"], "Poll", 0); }');
        $this->ConnectParent('{6DC3D946-0D31-450F-A8C6-C42DB8D7D4F1}');
        $this->RegisterVariableBoolean('CommunicationOK', 'Daten aktuell', '', 1);
        $this->RegisterVariableString('StatusText', 'USV-Status', '', 2);
        foreach (self::flags() as $ident=>$name) {
            $this->RegisterVariableBoolean($ident, $name, '', 10);
        }
        $this->ensureMeasurementProfiles();
        foreach (self::measurements() as $ident=>$spec) {
            $this->RegisterVariableFloat($ident, $spec[0], 'IPSUSV.' . $ident, 20);
        }
        $this->RegisterVariableInteger('LastSuccess', 'Letzter erfolgreicher Abruf', '~UnixTimestamp', 90);
        $this->RegisterVariableString('LastError', 'Kommunikationsfehler', '', 91);
    }

    private static function flags(): array
    {
        return ['OnBattery'=>'Akkubetrieb', 'UtilityFail'=>'Netzausfall',
            'BatteryLow'=>'Batterie schwach', 'Bypass'=>'Bypass aktiv',
            'FaultActive'=>'USV-Stoerung', 'TestActive'=>'Batterietest aktiv',
            'ShutdownActive'=>'Abschaltung aktiv'];
    }

    private static function measurements(): array
    {
        return ['BatteryCharge'=>['Batterieladung', '%', 0],
            'RuntimeMinutes'=>['Geschaetzte Restlaufzeit', ' min', 1],
            'LoadPercent'=>['Auslastung', '%', 0],
            'OutputVA'=>['Scheinleistung (aus U x I)', ' VA', 1],
            'OutputCurrent'=>['Ausgangsstrom', ' A', 1],
            'InputVoltage'=>['Eingangsspannung', ' V', 1],
            'OutputVoltage'=>['Ausgangsspannung', ' V', 1],
            'InputFrequency'=>['Eingangsfrequenz', ' Hz', 1],
            'OutputFrequency'=>['Ausgangsfrequenz', ' Hz', 1],
            'Temperature'=>['USV-Temperatur', ' °C', 1],
            'BatteryVoltageReported'=>['Batteriespannung (USV-Rohwert)', ' V', 1]];
    }

    private function ensureMeasurementProfiles(): void
    {
        foreach (self::measurements() as $ident=>$spec) {
            $profile = 'IPSUSV.' . $ident;
            if (!IPS_VariableProfileExists($profile)) {
                IPS_CreateVariableProfile($profile, 2);
            }
            // The old single association masked every valid numeric reading.
            // Repair already installed profiles when the instance is reapplied.
            foreach (IPS_GetVariableProfile($profile)['Associations'] as $association) {
                if ((float)$association['Value'] === -1.0
                    && $association['Name'] === 'Unbekannt' && $association['Icon'] === '') {
                    IPS_SetVariableProfileAssociation($profile, -1, '', '', -1);
                }
            }
            IPS_SetVariableProfileText($profile, '', $spec[1]);
            IPS_SetVariableProfileDigits($profile, $spec[2]);
            IPS_SetVariableProfileValues($profile, 0, 0, $spec[2] === 0 ? 1 : 0.1);
        }
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->ensureMeasurementProfiles();
        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        $this->RegisterMessage(0, IPS_KERNELSHUTDOWN);
        $this->SetBuffer('Session', json_encode($this->emptySession(), JSON_THROW_ON_ERROR));
        $this->SetValue('CommunicationOK', false);
        $this->SetValue('StatusText', 'Noch keine aktuellen Daten');
        $this->SetValue('LastError', '');
        $this->SetBuffer('Snapshot', '{}');
        $active = $this->ReadPropertyBoolean('Active');
        $this->SetTimerInterval('Poll', $active && IPS_GetKernelRunlevel() === KR_READY ? 500 : 0);
        $this->SetStatus(104);
        $this->SetSummary($this->ReadPropertyString('Model') . ' · USB/Serial · PI01');
    }

    public function MessageSink($TimeStamp, $SenderID, $Message, $Data)
    {
        if ($SenderID !== 0) return;
        if ($Message === IPS_KERNELSTARTED) {
            $this->SetTimerInterval('Poll', $this->ReadPropertyBoolean('Active') ? 500 : 0);
        } elseif ($Message === IPS_KERNELSHUTDOWN) {
            $this->SetTimerInterval('Poll', 0);
            $this->SetValue('CommunicationOK', false);
        }
    }

    private function emptySession(): array
    {
        return ['pending'=>'', 'sentAt'=>0.0, 'index'=>0, 'values'=>[],
            'nextAt'=>0.0, 'rx'=>'', 'generation'=>bin2hex(random_bytes(6))];
    }

    private function session(): array
    {
        return json_decode($this->GetBuffer('Session'), true) ?: $this->emptySession();
    }

    private function save(array $session): void
    {
        $this->SetBuffer('Session', json_encode($session, JSON_THROW_ON_ERROR));
    }

    private function fail(array &$session, string $reason): void
    {
        $this->SetValue('CommunicationOK', false);
        $this->SetValue('StatusText', 'Kommunikation gestoert');
        $this->SetValue('LastError', $reason);
        $this->SetStatus(201);
        $session = $this->emptySession();
        // Quiet interval discards delayed replies after a timeout/reconnect.
        $session['nextAt'] = microtime(true) + max(5, $this->ReadPropertyInteger('PollSeconds'));
    }

    /** Core dispatch also works while generated USV_* wrapper functions are unavailable. */
    public function RequestAction($Ident, $Value)
    {
        switch ($Ident) {
            case 'Poll':
                $this->Tick();
                return;
            case 'RequestStatus':
                $this->RequestStatus();
                return;
            case 'GetSnapshot':
                echo $this->GetSnapshot();
                return;
            default:
                throw new InvalidArgumentException('Unbekannte IPSUSV-Aktion: ' . $Ident);
        }
    }

    public function Tick(): void
    {
        if (!$this->ReadPropertyBoolean('Active') || IPS_GetKernelRunlevel() !== KR_READY) return;
        $lock = 'IPSUSV.' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 1000)) return;
        $command = ''; $generation = '';
        try {
            $s = $this->session();
            $now = microtime(true);
            if (!$this->HasActiveParent()) {
                $this->fail($s, 'Serial-Port nicht verbunden. USB-Treiber und COM-Port pruefen.');
            } elseif ($s['pending'] !== '') {
                if ($now - $s['sentAt'] >= max(1, min(10, $this->ReadPropertyInteger('TimeoutSeconds')))) {
                    $this->fail($s, 'Keine Antwort auf ' . $s['pending'] . '.');
                }
            } elseif ($now >= $s['nextAt']) {
                $command = IPSUSVProtocol::COMMANDS[$s['index']];
                $s['pending'] = $command;
                $s['sentAt'] = $now;
                $generation = $s['generation'];
            }
            $this->save($s);
        } finally { IPS_SemaphoreLeave($lock); }
        if ($command === '') return;
        // Never hold the receive lock while calling the I/O instance.
        try {
            $this->SendDebug('Abfrage', $command, 0);
            $this->SendDataToParent(json_encode([
                'DataID'=>'{79827379-F36E-4ADA-8A95-5F8D1DC92FA9}',
                'Buffer'=>IPSUSVProtocol::request($command),
            ], JSON_THROW_ON_ERROR));
        } catch (Throwable $e) {
            if (!IPS_SemaphoreEnter($lock, 1000)) return;
            try {
                $s = $this->session();
                if ($s['generation'] === $generation && $s['pending'] === $command) {
                    $this->fail($s, 'Senden fehlgeschlagen: ' . $e->getMessage());
                    $this->save($s);
                }
            } finally { IPS_SemaphoreLeave($lock); }
        }
    }

    public function ReceiveData($JSONString)
    {
        if (!$this->ReadPropertyBoolean('Active') || IPS_GetKernelRunlevel() !== KR_READY) return;
        $data = json_decode($JSONString, true);
        if (!is_array($data) || ($data['DataID'] ?? '') !== '{018EF6B5-AB94-40C6-AA53-46943E824ACF}'
            || !is_string($data['Buffer'] ?? null)) return;
        $lock = 'IPSUSV.' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 1000)) return;
        try {
            $s = $this->session();
            if ($s['pending'] === '') return;
            $s['rx'] .= $data['Buffer'];
            if (strlen($s['rx']) > 4096) {
                $this->fail($s, 'Empfangspuffer zu gross.');
            } else {
                while (($end = strpos($s['rx'], "\r")) !== false) {
                    $frame = ltrim(substr($s['rx'], 0, $end), "\n");
                    $s['rx'] = substr($s['rx'], $end + 1);
                    if ($frame === '' || $frame === $s['pending']) continue; // Optional local echo.
                    if ($s['pending'] === '') continue;
                    $command = $s['pending'];
                    try {
                        $values = IPSUSVProtocol::parse($command, $frame);
                    } catch (Throwable $e) {
                        $this->SendDebug('Unerwartete Antwort auf ' . $command, bin2hex($frame), 0);
                        $this->fail($s, $command . ': ' . $e->getMessage());
                        break;
                    }
                    $this->SendDebug('Antwort ' . $command, $frame, 0);
                    $s['values'] = array_replace($s['values'], $values);
                    $s['pending'] = '';
                    $s['index']++;
                    if ($s['index'] === count(IPSUSVProtocol::COMMANDS)) {
                        $this->publish(IPSUSVProtocol::summarize($s['values']));
                        $s = $this->emptySession();
                        $s['nextAt'] = microtime(true) + max(5, $this->ReadPropertyInteger('PollSeconds'));
                        break;
                    }
                }
            }
            $this->save($s);
        } finally { IPS_SemaphoreLeave($lock); }
    }

    private function publish(array $values): void
    {
        // Publish only variables registered by this module. Protocol metadata,
        // including BatteryStringsConfigured, stays in the diagnostic snapshot.
        foreach (self::flags() as $ident=>$name) {
            if (array_key_exists($ident, $values)) $this->SetValue($ident, (bool)$values[$ident]);
        }
        foreach (self::measurements() as $ident=>$spec) {
            if (array_key_exists($ident, $values)) $this->SetValue($ident, (float)$values[$ident]);
        }
        if (isset($values['StatusText'])) $this->SetValue('StatusText', (string)$values['StatusText']);
        if (!isset($values['Temperature'])) $this->SetValue('Temperature', -1.0);
        $now = time();
        $this->SetValue('LastSuccess', $now);
        $this->SetValue('LastError', '');
        $this->SetValue('CommunicationOK', true);
        $this->SetStatus(102);
        $this->SetBuffer('Snapshot', json_encode(['observedAt'=>$now, 'values'=>$values], JSON_THROW_ON_ERROR));
    }

    /** One coherent, read-only snapshot for scripts; stale values are not current. */
    public function GetSnapshot(): string
    {
        $snapshot = json_decode($this->GetBuffer('Snapshot'), true) ?: [];
        $fresh = IPS_GetKernelRunlevel() === KR_READY && $this->ReadPropertyBoolean('Active') && $this->HasActiveParent()
            && $this->GetValue('CommunicationOK')
            && time() - (int)($snapshot['observedAt'] ?? 0) <= $this->MaxAgeSeconds();
        return json_encode(['provider'=>'IPSUSV', 'moduleBuild'=>self::MODULE_BUILD,
            'model'=>$this->ReadPropertyString('Model'),
            'current'=>$fresh, 'maxAgeSeconds'=>$this->MaxAgeSeconds(),
            'observedAt'=>$snapshot['observedAt'] ?? null,
            'values'=>$fresh ? ($snapshot['values'] ?? []) : [],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    public function MaxAgeSeconds(): int
    {
        return max(30, max(5, $this->ReadPropertyInteger('PollSeconds')) + 4 * max(1, min(10, $this->ReadPropertyInteger('TimeoutSeconds'))) + 10);
    }

    public function RequestStatus(): void
    {
        $lock = 'IPSUSV.' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 1000)) return;
        try {
            $s = $this->session();
            if ($s['pending'] === '' && $s['index'] === 0) $s['nextAt'] = 0;
            $this->save($s);
        } finally { IPS_SemaphoreLeave($lock); }
        $this->Tick();
    }

    private function BuildOriginalConfigurationForm()
    {
        return json_encode([
            'elements'=>[
                ['type'=>'Label', 'caption'=>'APC Easy UPS über USB.'],
                ['type'=>'CheckBox', 'name'=>'Active', 'caption'=>'USV-Abfragen aktivieren'],
                ['type'=>'ValidationTextBox', 'name'=>'Model', 'caption'=>'Modell / Anzeigename'],
                ['type'=>'NumberSpinner', 'name'=>'PollSeconds', 'caption'=>'Abrufpause in Sekunden', 'minimum'=>5, 'maximum'=>300],
                ['type'=>'NumberSpinner', 'name'=>'TimeoutSeconds', 'caption'=>'Antwort-Timeout in Sekunden', 'minimum'=>1, 'maximum'=>10],
                ['type'=>'Label', 'caption'=>'Im verbundenen Serial Port den USB-COM-Port mit 2400 Baud, 8 Datenbits, keiner Paritaet, 1 Stopbit einstellen. PowerChute darf diesen Port nicht gleichzeitig verwenden.'],
            ],
            'actions'=>[
                ['type'=>'Button', 'caption'=>'Jetzt abfragen', 'onClick'=>'IPS_RequestAction($id, "RequestStatus", 0);'],
                ['type'=>'Button', 'caption'=>'Diagnose anzeigen', 'onClick'=>'IPS_RequestAction($id, "GetSnapshot", 0);'],
            ],
            'status'=>[
                ['code'=>102, 'icon'=>'active', 'caption'=>'USV-Daten aktuell'],
                ['code'=>104, 'icon'=>'inactive', 'caption'=>'Inaktiv / noch keine Daten'],
                ['code'=>201, 'icon'=>'error', 'caption'=>'Kommunikation gestoert – LastError und Debug pruefen'],
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
