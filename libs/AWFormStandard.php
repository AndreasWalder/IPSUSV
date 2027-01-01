<?php
/** Shared, presentation-only form standard. Keep existing settings and actions. */
if (!class_exists('AWFormStandard202701', false)) {
    final class AWFormStandard202701
    {
        public static function render($raw, $metadataFile, $prefix, $layout = '', $replaceHeader = false)
        {
            $form = json_decode($raw);
            if (!is_object($form)) return $raw;
            if (!isset($form->elements) || !is_array($form->elements)) $form->elements = array();
            $meta = is_readable($metadataFile) ? json_decode(file_get_contents($metadataFile), true) : array();
            $title = (isset($meta['name']) ? $meta['name'] : $layout) . ' · Version ' .
                (isset($meta['version']) ? $meta['version'] : 'unbekannt') . ' · Build ' .
                (isset($meta['build']) ? $meta['build'] : 'unbekannt');
            if ($replaceHeader && isset($form->elements[0]) && $form->elements[0]->type === 'Label') array_shift($form->elements);
            self::organize($form, $layout);
            $header = (object)array('type'=>'Label', 'caption'=>$title, 'label'=>$title);
            $refresh = (object)array('type'=>'Button','name'=>'AWRefreshForm','caption'=>'Formular aktualisieren','label'=>'Formular aktualisieren',
                'confirm'=>'Gespeicherte Einstellungen anzeigen? Nicht gespeicherte Eingaben können verloren gehen. Erst Übernehmen, falls nötig.',
                'onClick'=>$prefix . '_RefreshConfigurationForm($id);');
            array_unshift($form->elements, $header, $refresh);
            self::resize($form);
            $encoded = json_encode($form, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return is_string($encoded) ? $encoded : $raw;
        }

        private static function caption($item)
        {
            return isset($item->caption) ? $item->caption : (isset($item->label) ? $item->label : '');
        }
        private static function name($item) { return isset($item->name) ? $item->name : ''; }
        private static function panel($title, $items, $open = false)
        {
            return (object)array('type'=>'ExpansionPanel','caption'=>$title,'expanded'=>$open,'items'=>$items);
        }
        private static function group(&$items, $title, $predicate, $open = false)
        {
            $keep = array(); $group = array();
            foreach ($items as $item) {
                if ($predicate($item)) $group[] = $item;
                else $keep[] = $item;
            }
            if ($group) $keep[] = self::panel($title, $group, $open);
            $items = $keep;
        }
        private static function matchNames($names)
        {
            return function($item) use ($names) { return in_array(self::name($item), $names, true); };
        }
        private static function matchCaptions($names)
        {
            return function($item) use ($names) { return in_array(self::caption($item), $names, true); };
        }
        private static function organize($form, $layout)
        {
            if (!isset($form->actions) || !is_array($form->actions)) $form->actions = array();
            switch ($layout) {
                case 'IPSDeviceOnlineService':
                    // Each configured device has the same six saved properties.
                    for ($i=1; $i<=4; $i++) {
                        self::group($form->elements, 'Gerät '.$i, function($item) use($i) {
                            return preg_match('/^(device|user|macaddress|hostname|dhcpType|active)'.$i.'$/', self::name($item)) === 1;
                        });
                    }
                    self::group($form->elements,'Diagnoseparameter',function($item){return strpos(self::name($item),'Debug')===0 || in_array(self::caption($item),array('Ip Adresse für Debug:','Angezeigte Mac-Adresse:','Angezeigter Hostname:'),true);});
                    // Legacy text-only separators do not belong above the grouped controls.
                    $form->elements=array_values(array_filter($form->elements,function($item){
                        if($item->type!=='Label')return true;
                        $caption=trim(self::caption($item));
                        return $caption!=='' && !preg_match('/^[-=*_# ]+$/',$caption);
                    }));
                    break;
                case 'IPSAlarm':
                    self::group($form->elements,'Push-Nachricht',function($item){return in_array(self::name($item),array('PushNachricht','PushAktiv','PushInstanceID'),true)||self::caption($item)==='Auswahl Ipsymcon WebFront Konfiguration für Pushnachricht:';});
                    self::group($form->elements,'Alexa-Durchsage',function($item){return in_array(self::name($item),array('AlexaNachricht','AlexaAktiv','ListAlexaDevices'),true)||self::caption($item)==='Auswahl Ipsymcon Alexa Geräte für Textnachricht:';});
                    $form->elements=array_values(array_filter($form->elements,function($item){return $item->type!=='Label'||self::caption($item)!=='Push-Nachricht Einstellungen:';}));
                    break;
                case 'IPSTimer':
                    self::group($form->elements,'Visualisierung',function($item){return in_array(self::name($item),array('SchalterEnable','TasterEnable'),true)||self::caption($item)==='Style im Webfront:';});
                    break;
                case 'IPSBewaesserung':
                    self::group($form->elements,'Bewässerungszonen',function($item){return preg_match('/^(ZoneName|AktorID)([1-9]|10)$/',self::name($item))===1;},true);
                    self::group($form->actions,'Wartung und manuelle Eingriffe',function($item){return $item->type==='Button';});
                    break;
                case 'IPSHomeAssistantConnector':
                case 'IPSHomeAssistantPergola':
                    self::group($form->actions,'Manuelle Gerätetests – schalten reale Geräte',function($item){return true;});
                    break;
                case 'IPSPVRegelung':
                    self::group($form->actions,'Manuelle Ausführung und Wartung',self::matchCaptions(array('Jetzt ausführen','State zurücksetzen')));
                    break;
                case 'IPSAdaptiveHeating':
                    self::group($form->elements,'Messquellen und technische Vorgaben',self::matchNames(array('HumidityRootID','OutdoorID','FlowID','ReturnID','DisableReturnSensor','FlowTargetID','PumpID','PumpContinuousExpected','PumpRequestID','LearningStart')));
                    self::group($form->actions,'Archiv- und Anlagendiagnose',self::matchNames(array('PlantSchemaSourceTable','ArchiveReviewTable','FlowEpisodeTable','StationEnergyTable','StoveCandidateTable','HeatRoomReviewTable','ScheduleEvidenceTable')));
                    self::group($form->actions,'Einrichtung und Objektbaum-Import',self::matchCaptions(array('Alles automatisch aus Objektbaum übernehmen')));
                    break;
                case 'IPSDanfossECL':
                    self::group($form->actions,'Register-Vollscan und Inbetriebnahme',function($item){return in_array(self::caption($item),array('Vollscan starten / fortsetzen (alle Register)','Vollscan pausieren','Vollscan zurücksetzen','Registerplan anzeigen','Bis zu 12 ausgewählte fehlende Leseinstanzen anlegen'),true)||strpos(self::caption($item),'Vollscan:')===0;});
                    self::group($form->actions,'Bestandsübernahme und Rücknahme',function($item){return in_array(self::caption($item),array('Übernahmeplan erstellen (nur prüfen)','Geprüfte Übernahme ausführen (Instanzen verschieben)','Übernahme rückgängig machen (unveränderte Instanzen)'),true)||strpos(self::caption($item),'Übernahmeplan (JSON)')===0;});
                    self::group($form->actions,'Fernwärmeverbrauch',function($item){return in_array(self::caption($item),array('Verbrauchsvorschau erstellen (keine Werte ändern)','Verbrauch jetzt aktualisieren (nur nach Aktivierung)'),true)||strpos(self::caption($item),'Verbrauchsergebnis mit')===0;});
                    break;
            }
        }

        private static function resize($node)
        {
            if (is_object($node)) {
                if (isset($node->type) && $node->type==='List' && isset($node->rowCount) && $node->rowCount>0
                    && self::name($node)!=='ListWochentage') {
                    $editable = !empty($node->add) || !empty($node->delete);
                    foreach (isset($node->columns)?$node->columns:array() as $column) {
                        if (isset($column->edit)) $editable=true;
                    }
                    if ($editable) {
                        $count = isset($node->values) && is_array($node->values) ? count($node->values) : 0;
                        $node->rowCount = max((int)$node->rowCount, min(26, max(15,$count)));
                    }
                }
                foreach ($node as $key=>$child) {
                    if ($key==='values' || $key==='options') continue;
                    self::resize($child);
                }
            } elseif (is_array($node)) {
                foreach ($node as $child) self::resize($child);
            }
        }
    }
}
