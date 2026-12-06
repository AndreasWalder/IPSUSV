<?php
declare(strict_types=1);

define('KR_READY', 1);
define('IPS_KERNELSTARTED', 2);
define('IPS_KERNELSHUTDOWN', 3);
$GLOBALS['runlevel'] = KR_READY;
function IPS_GetKernelRunlevel(): int { return $GLOBALS['runlevel']; }

function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function fails(callable $fn, string $message): void {
    try { $fn(); } catch (Throwable $e) { return; }
    throw new RuntimeException($message);
}
function IPS_VariableProfileExists(string $name): bool { return isset($GLOBALS['profiles'][$name]); }
function IPS_CreateVariableProfile(string $name, int $type): void { $GLOBALS['profiles'][$name] = $type; }
function IPS_SetVariableProfileText(...$args): void {}
function IPS_SetVariableProfileDigits(...$args): void {}
function IPS_SetVariableProfileAssociation(...$args): void {}
function IPS_SemaphoreEnter(string $key, int $timeout): bool {
    check(empty($GLOBALS['locks'][$key]), 'No nested I/O lock');
    $GLOBALS['locks'][$key] = true; return true;
}
function IPS_SemaphoreLeave(string $key): void { $GLOBALS['locks'][$key] = false; }
class IPSModule
{
    public int $InstanceID = 1234;
    public array $properties = [], $values = [], $buffers = [], $timers = [], $sent = [], $types = [];
    public bool $connected = true, $sendFails = false;
    public int $status = 0;
    public function __construct() { $this->Create(); }
    public function Create() {}
    public function ApplyChanges() {}
    public function RegisterPropertyBoolean($n, $v) { $this->properties[$n] ??= $v; }
    public function RegisterPropertyInteger($n, $v) { $this->properties[$n] ??= $v; }
    public function RegisterPropertyString($n, $v) { $this->properties[$n] ??= $v; }
    public function ReadPropertyBoolean($n) { return $this->properties[$n]; }
    public function ReadPropertyInteger($n) { return $this->properties[$n]; }
    public function ReadPropertyString($n) { return $this->properties[$n]; }
    public function RegisterTimer($n, $v, $script) { $this->timers[$n] = $v; }
    public function SetTimerInterval($n, $v) { $this->timers[$n] = $v; }
    public function ConnectParent($id) {}
    public function RegisterMessage(...$args) {}
    public function RegisterVariableBoolean($n, ...$args) { $this->values[$n] = false; $this->types[$n]='boolean'; }
    public function RegisterVariableInteger($n, ...$args) { $this->values[$n] = 0; $this->types[$n]='integer'; }
    public function RegisterVariableFloat($n, ...$args) { $this->values[$n] = 0.0; $this->types[$n]='double'; }
    public function RegisterVariableString($n, ...$args) { $this->values[$n] = ''; $this->types[$n]='string'; }
    public function SetValue($n, $v) { check(isset($this->types[$n]) && gettype($v)===$this->types[$n], 'Declared type for '.$n); $this->values[$n] = $v; }
    public function GetValue($n) { return $this->values[$n]; }
    public function SetBuffer($n, $v) { $this->buffers[$n] = $v; }
    public function GetBuffer($n) { return $this->buffers[$n] ?? ''; }
    public function SetStatus($code) { $this->status = $code; }
    public function SetSummary($text) {}
    public function HasActiveParent() { return $this->connected; }
    public function SendDebug(...$args) {}
    public function SendDataToParent($json) {
        check(empty($GLOBALS['locks']['IPSUSV.'.$this->InstanceID]), 'Send happens outside receive lock');
        if ($this->sendFails) throw new RuntimeException('USB disconnected');
        $this->sent[] = json_decode($json, true); return true;
    }
}
require __DIR__ . '/../USV/module.php';

$qgs = '(234.9 50.0 229.8 50.0 001.7 038 369.1 ---.- 040.5 ---.- 025.0 100000000001';
$general = IPSUSVProtocol::parse('QGS', $qgs);
check($general['LoadPercent'] === 38.0 && $general['OutputVA'] === 390.7, 'Percent and derived apparent power');
check($general['UtilityFail'] === false && $general['FaultActive'] === false, 'Status bit offsets');
$battery = IPSUSVProtocol::parse('QBV', '(040.5 03 04 100 00288');
check($battery['RuntimeMinutes'] === 288.0 && $battery['BatteryStringsConfigured'] === 4, 'Long runtime field is minutes');
check(IPSUSVProtocol::parse('QBV', '(040.5 03 04 000 00000')['BatteryCharge'] === 0.0, 'Zero charge is a valid measurement');
foreach (['S', 'T', 'PE', 'BATN3', "QGS\rS"] as $bad) fails(fn()=>IPSUSVProtocol::request($bad), 'No control command');
fails(fn()=>IPSUSVProtocol::parse('QPI', '(PI30'), 'Different protocols are not silently accepted');
fails(fn()=>IPSUSVProtocol::parse('QGS', substr($qgs, 0, -1)), 'Reject truncated status');
fails(fn()=>IPSUSVProtocol::parse('QGS', str_replace('038', '00A', $qgs)), 'Reject invalid load');
fails(fn()=>IPSUSVProtocol::parse('QBV', '(040.5 03 04 101 00288'), 'Reject impossible charge');
fails(fn()=>IPSUSVProtocol::parse('QBV', '(NAK'), 'Unsupported battery query must not invent values');

$module = new USV();
$module->ApplyChanges(); $module->Tick();
check($module->sent === [] && $module->timers['Poll'] === 0, 'Opt-in polling');
$module->properties['Active'] = true; $module->ApplyChanges();
$feed = static function(string $frame) use ($module): void {
    $module->ReceiveData(json_encode(['DataID'=>'{018EF6B5-AB94-40C6-AA53-46943E824ACF}', 'Buffer'=>$frame], JSON_THROW_ON_ERROR));
};
foreach (['QPI'=>"(PI01\r", 'QGS'=>$qgs."\r", 'QMOD'=>"(L\r", 'QBV'=>"(040.5 03 04 100 00288\r"] as $command=>$frame) {
    $module->Tick();
    check(end($module->sent)['Buffer'] === $command."\r", 'One ordered request: '.$command);
    $module->Tick();
    check(end($module->sent)['Buffer'] === $command."\r", 'In-flight request is not duplicated');
    $feed(substr($frame, 0, 2));
    check(!$module->values['CommunicationOK'], 'Partial cycle is not published');
    $feed(substr($frame, 2));
}
check(count($module->sent) === 4 && $module->values['CommunicationOK'], 'Complete cycle publishes exactly once');
$snapshot = json_decode($module->GetSnapshot(), true);
check($snapshot['current'] && $snapshot['values']['RuntimeMinutes'] === 288, 'Coherent live snapshot');
check($module->values['StatusText'] === 'Netzbetrieb', 'Correct status label');

// First outage cycle: separate mode and immediate utility bit both indicate battery supply.
$module->RequestStatus(); $feed("(PI01\r");
$module->Tick(); $feed(substr($qgs,0,65).'1'.substr($qgs,66)."\r");
$module->Tick(); $feed("(B\r");
$module->Tick(); $feed("(039.1 03 04 090 00250\r");
check($module->values['OnBattery'] && $module->values['UtilityFail'], 'Real power failure telemetry');

// Missing reply, delayed bytes, disconnect, stale data and reconnect.
$module->RequestStatus();
$s = json_decode($module->buffers['Session'], true); $s['sentAt'] = microtime(true)-20;
$module->buffers['Session'] = json_encode($s); $module->Tick();
check(!$module->values['CommunicationOK'] && str_contains($module->values['LastError'], 'QPI'), 'Timeout invalidates all current data');
$feed("(PI01\r");
check(json_decode($module->buffers['Session'],true)['index']===0, 'Late reply during quiet interval ignored');
check(json_decode($module->GetSnapshot(),true)['values']===[], 'Never export stale values after a timeout');
$module->connected=false; $module->Tick();
check(str_contains($module->values['LastError'], 'COM-Port'), 'Disconnected parent is diagnosed');
$module->connected=true; $module->sendFails=true; $module->RequestStatus();
check(str_contains($module->values['LastError'], 'Senden fehlgeschlagen'), 'Send failure detected');
$module->sendFails=false; $module->RequestStatus(); $feed("(PI99\r");
check(str_contains($module->values['LastError'], 'PI01'), 'Handshake rejects unsupported firmware');
$module->properties['Active']=false; $module->ApplyChanges();
check(!json_decode($module->GetSnapshot(),true)['current'], 'Deactivation revokes a previously valid snapshot');
$form=json_decode($module->GetConfigurationForm(),true,32,JSON_THROW_ON_ERROR);
check(count($form['status'])===3, 'Configuration form is valid JSON');
$module->properties['Active']=true; $GLOBALS['runlevel']=0; $module->ApplyChanges();
$count=count($module->sent); $module->Tick();
check($module->timers['Poll']===0 && count($module->sent)===$count, 'No polling before kernel startup');
$GLOBALS['runlevel']=KR_READY; $module->MessageSink(0,0,IPS_KERNELSTARTED,[]);
check($module->timers['Poll']===500, 'Kernel startup activates enabled polling');
$module->MessageSink(0,0,IPS_KERNELSHUTDOWN,[]);
check($module->timers['Poll']===0 && !$module->values['CommunicationOK'], 'Shutdown stops polling and revokes freshness');
echo "USV protocol and polling tests passed.\n";
