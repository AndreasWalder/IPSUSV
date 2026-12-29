<?php
declare(strict_types=1);

define('KR_READY', 1);
define('IPS_KERNELSTARTED', 2);
define('IPS_KERNELSHUTDOWN', 3);
$GLOBALS['runlevel'] = KR_READY;
function IPS_GetKernelRunlevel(): int { return $GLOBALS['runlevel']; }
function IPS_InstanceExists(int $id): bool { return isset($GLOBALS['instances'][$id]); }
function IPS_RequestAction(int $id, string $ident, mixed $value): bool {
    if (!IPS_InstanceExists($id)) throw new RuntimeException('Instance does not exist');
    $GLOBALS['coreRequests'][] = [$id, $ident, $value];
    $GLOBALS['instances'][$id]->RequestAction($ident, $value);
    return true;
}

function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function fails(callable $fn, string $message): void {
    try { $fn(); } catch (Throwable $e) { return; }
    throw new RuntimeException($message);
}
function IPS_VariableProfileExists(string $name): bool { return isset($GLOBALS['profiles'][$name]); }
function IPS_CreateVariableProfile(string $name, int $type): void {
    $GLOBALS['profiles'][$name] = ['ProfileType'=>$type, 'Associations'=>[], 'StepSize'=>0, 'Prefix'=>'', 'Suffix'=>'', 'Digits'=>0];
}
function IPS_GetVariableProfile(string $name): array { return $GLOBALS['profiles'][$name]; }
function IPS_SetVariableProfileText(string $name, string $prefix, string $suffix): void {
    $GLOBALS['profiles'][$name]['Prefix']=$prefix; $GLOBALS['profiles'][$name]['Suffix']=$suffix;
}
function IPS_SetVariableProfileDigits(string $name, int $digits): void { $GLOBALS['profiles'][$name]['Digits']=$digits; }
function IPS_SetVariableProfileValues(string $name, float $min, float $max, float $step): void {
    $GLOBALS['profiles'][$name]['MinValue']=$min; $GLOBALS['profiles'][$name]['MaxValue']=$max; $GLOBALS['profiles'][$name]['StepSize']=$step;
}
function IPS_SetVariableProfileAssociation(string $name, float $value, string $label, string $icon, int $color): void {
    $associations=&$GLOBALS['profiles'][$name]['Associations'];
    $associations=array_values(array_filter($associations, static fn(array $a): bool => (float)$a['Value']!==$value));
    if ($label!=='' || $icon!=='') $associations[]=['Value'=>$value, 'Name'=>$label, 'Icon'=>$icon, 'Color'=>$color];
}
function IPS_SemaphoreEnter(string $key, int $timeout): bool {
    check(empty($GLOBALS['locks'][$key]), 'No nested I/O lock');
    $GLOBALS['locks'][$key] = true; return true;
}
function IPS_SemaphoreLeave(string $key): void { $GLOBALS['locks'][$key] = false; }
class IPSModule
{
    public int $InstanceID = 1234;
    public array $properties = [], $values = [], $buffers = [], $timers = [], $timerScripts = [], $sent = [], $types = [];
    public bool $connected = true, $sendFails = false;
    public int $status = 0;
    public function __construct() { $GLOBALS['instances'][$this->InstanceID] = $this; $this->Create(); }
    public function Create() {}
    public function ApplyChanges() {}
    public function RegisterPropertyBoolean($n, $v) { $this->properties[$n] ??= $v; }
    public function RegisterPropertyInteger($n, $v) { $this->properties[$n] ??= $v; }
    public function RegisterPropertyString($n, $v) { $this->properties[$n] ??= $v; }
    public function ReadPropertyBoolean($n) { return $this->properties[$n]; }
    public function ReadPropertyInteger($n) { return $this->properties[$n]; }
    public function ReadPropertyString($n) { return $this->properties[$n]; }
    public function RegisterTimer($n, $v, $script) { $this->timers[$n] = $v; $this->timerScripts[$n] = $script; }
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
foreach ($GLOBALS['profiles'] as $profile) {
    check($profile['Associations']===[] && $profile['StepSize']>0, 'New measurement profiles render numeric values');
}
// Reproduce a live installation of build 2: valid values hidden by the old association.
$module->values['RuntimeMinutes']=328.0;
IPS_SetVariableProfileAssociation('IPSUSV.RuntimeMinutes', -1, 'Unbekannt', '', -1);
IPS_SetVariableProfileValues('IPSUSV.RuntimeMinutes', 0, 0, 0);
$module->ApplyChanges(); $module->Tick();
check($GLOBALS['profiles']['IPSUSV.RuntimeMinutes']['Associations']===[]
    && $GLOBALS['profiles']['IPSUSV.RuntimeMinutes']['StepSize']>0, 'ApplyChanges repairs existing profiles without recreating the instance');
check($module->values['RuntimeMinutes']===328.0, 'Profile migration preserves the last measured numeric value');
check($GLOBALS['profiles']['IPSUSV.RuntimeMinutes']['Suffix']===' min'
    && $GLOBALS['profiles']['IPSUSV.RuntimeMinutes']['Digits']===1
    && $GLOBALS['profiles']['IPSUSV.BatteryCharge']['Suffix']==='%', 'Numeric profiles retain units and precision');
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

// Battery configuration and future protocol metadata have no Symcon variables.
// Publishing them must not attempt SetValue on their identifiers or abort the cycle.
$diagnosticValues = $snapshot['values'];
$diagnosticValues['BatteryCountConfigured'] = 3;
$diagnosticValues['BatteryStringsConfigured'] = 5;
$diagnosticValues['VendorDiagnostics'] = ['firmware'=>'test'];
(new ReflectionMethod(USV::class, 'publish'))->invoke($module, $diagnosticValues);
foreach (['Protocol', 'Mode', 'BatteryCountConfigured', 'BatteryStringsConfigured', 'VendorDiagnostics'] as $metadata) {
    check(!array_key_exists($metadata, $module->values), 'No writes to unregistered metadata variable ' . $metadata);
}
$published = json_decode($module->GetSnapshot(), true);
check($published['current'] && $module->values['CommunicationOK'] && $module->status === 102,
    'Diagnostic-only fields do not interrupt a successful measurement update');
check($published['values']['BatteryStringsConfigured'] === 5
    && $module->values['RuntimeMinutes'] === 288.0 && $module->values['BatteryCharge'] === 100.0,
    'Battery metadata remains available in the snapshot and live readings are published');
$manifest = json_decode(file_get_contents(__DIR__ . '/../library.json'), true);
check($published['moduleBuild'] === $manifest['build'], 'Diagnostic build matches the installed library manifest');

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

// Execute the actual registered timer script without any generated USV_* functions.
check(!function_exists('USV_Tick') && !function_exists('USV_RequestStatus')
    && !function_exists('USV_GetSnapshot'), 'Regression setup has no generated module wrappers');
$timerModule = new USV();
$timerModule->properties['Active'] = true;
$timerModule->ApplyChanges();
$_IPS = ['TARGET'=>$timerModule->InstanceID];
$requestsBefore = count($GLOBALS['coreRequests'] ?? []);
$GLOBALS['runlevel'] = 0;
eval($timerModule->timerScripts['Poll']);
check(count($GLOBALS['coreRequests'] ?? []) === $requestsBefore && $timerModule->sent === [],
    'Registered timer is quiet before kernel readiness');
$GLOBALS['runlevel'] = KR_READY;
eval($timerModule->timerScripts['Poll']);
check(count($GLOBALS['coreRequests']) === $requestsBefore + 1
    && end($GLOBALS['coreRequests'])[1] === 'Poll'
    && end($timerModule->sent)['Buffer'] === "QPI\r",
    'Actual timer dispatch starts USB polling without USV_Tick');
$_IPS['TARGET'] = $timerModule->InstanceID + 1;
$requestsBefore = count($GLOBALS['coreRequests']);
eval($timerModule->timerScripts['Poll']);
check(count($GLOBALS['coreRequests']) === $requestsBefore, 'Queued timer ignores a deleted target instance');

// Execute both real form callbacks through the same core dispatcher.
$timerForm = json_decode($timerModule->GetConfigurationForm(), true, 32, JSON_THROW_ON_ERROR);
$id = $timerModule->InstanceID;
$sentBefore = count($timerModule->sent);
eval($timerForm['actions'][0]['onClick']);
check(end($GLOBALS['coreRequests'])[1] === 'RequestStatus'
    && count($timerModule->sent) === $sentBefore, 'Manual refresh shares the in-flight polling guard');
ob_start();
eval($timerForm['actions'][1]['onClick']);
$diagnosticOutput = ob_get_clean();
check(json_decode($diagnosticOutput, true, 32, JSON_THROW_ON_ERROR)['moduleBuild'] === $manifest['build'],
    'Diagnostic button returns JSON without USV_GetSnapshot');
fails(static fn()=>IPS_RequestAction($id, 'Shutdown', 0), 'Unknown action must be rejected');
$timerModule->properties['Active'] = false;
$timerModule->ApplyChanges();
$_IPS['TARGET'] = $timerModule->InstanceID;
$sentBefore = count($timerModule->sent);
eval($timerModule->timerScripts['Poll']);
check(count($timerModule->sent) === $sentBefore, 'Disabled polling sends nothing through a queued callback');

echo "USV protocol, timer dispatch and polling tests passed.\n";
