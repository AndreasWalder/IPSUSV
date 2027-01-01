<?php
require_once dirname(__DIR__) . '/libs/AWFormStandard.php';
function ensureStandard($value, $message) { if (!$value) throw new RuntimeException($message); }
function collectControls($items, &$out) {
    foreach ($items as $item) {
        if (isset($item->items)) collectControls($item->items, $out);
        if (isset($item->name)) $out['field:'.$item->name] = $item;
        if ($item->type==='Button' && isset($item->onClick)) $out['action:'.$item->onClick] = $item;
    }
}
$file=tempnam(sys_get_temp_dir(),'aw-meta');
file_put_contents($file, json_encode(array('name'=>'Demo','version'=>'1.2','build'=>3)));
try {
    $fixture=json_encode(array('elements'=>array(
        array('type'=>'SelectVariable','name'=>'GatewayID','value'=>42),
        array('type'=>'List','name'=>'Scenes','rowCount'=>5,'add'=>true,'changeOrder'=>true,'columns'=>array(array('name'=>'target','save'=>true,'edit'=>array('type'=>'SelectVariable'))),'values'=>array(array('target'=>42))),
        array('type'=>'List','name'=>'ReadOnly','rowCount'=>6,'values'=>array(array('x'=>1))),
        array('type'=>'List','name'=>'ListWochentage','rowCount'=>7,'add'=>true)),
        'actions'=>array(array('type'=>'Button','caption'=>'Vollscan zurücksetzen','onClick'=>'OriginalReset($id);','confirm'=>'Keep this')),
        'status'=>array(array('code'=>102,'caption'=>'OK'))));
    $before=json_decode($fixture);
    $after=json_decode(AWFormStandard202701::render($fixture,$file,'Demo','IPSDanfossECL'));
    ensureStandard($after->elements[0]->caption==='Demo · Version 1.2 · Build 3','dynamic metadata');
    ensureStandard($after->elements[1]->onClick==='Demo_RefreshConfigurationForm($id);','explicit refresh');
    ensureStandard(isset($after->elements[1]->confirm),'confirmation');
    $fields=array();collectControls($after->elements,$fields);collectControls($after->actions,$fields);
    ensureStandard($fields['field:Scenes']->rowCount===15 && $fields['field:Scenes']->changeOrder===true,'editable ordered list');
    ensureStandard($fields['field:ReadOnly']->rowCount===6 && $fields['field:ListWochentage']->rowCount===7,'small/fixed lists preserved');
    ensureStandard($fields['field:GatewayID']->value===42 && $fields['action:OriginalReset($id);']->confirm==='Keep this','properties and action guards preserved');
    ensureStandard(json_encode($after->status)===json_encode($before->status),'status unchanged');
    // Real static forms can be supplied as arguments to check all named controls and actions.
    for($i=1;$i<count($argv);$i+=2) {
        $raw=file_get_contents($argv[$i+1]);$old=json_decode($raw);
        $new=json_decode(AWFormStandard202701::render($raw,$file,'Demo',$argv[$i]));
        $expected=array();$actual=array();
        collectControls(isset($old->elements)?$old->elements:array(),$expected);
        collectControls(isset($old->actions)?$old->actions:array(),$expected);
        collectControls($new->elements,$actual);collectControls($new->actions,$actual);
        foreach($expected as $key=>$item) {
            ensureStandard(isset($actual[$key]),$argv[$i].' missing '.$key);
            $fresh=clone $actual[$key];
            if(isset($item->rowCount)) $fresh->rowCount=$item->rowCount;
            ensureStandard(json_encode($item)===json_encode($fresh),$argv[$i].' changed '.$key);
        }
        echo $argv[$i].": original properties and callbacks preserved.\n";
    }
    echo "Shared form standard tests passed.\n";
} finally { unlink($file); }
