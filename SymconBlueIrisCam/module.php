<?php

    require_once __DIR__ . '/../libs/DataMessage.php';
require_once __DIR__ . '/../libs/StreamMedia.php';
require_once __DIR__ . '/../libs/SnapshotMedia.php';
require_once __DIR__ . '/../libs/OpenHomeAlarmLink.php';

    use BlueIris\DataMessage;
use BlueIris\StreamMedia;
use BlueIris\SnapshotMedia;
use BlueIris\OpenHomeAlarmLink;

    // Klassendefinition
    class SymconBlueIrisCam extends IPSModule {
        public function __construct(int $InstanceID) {
            parent::__construct($InstanceID);
        }

        public function Create() {
            parent::Create();

            $this->ConnectParent("{E138AFDC-D1E0-B462-A5E5-AF24F57D4686}");

            // Modul-Eigenschaftserstellung
            $this->RegisterPropertyString("ShortName", "");
            $this->RegisterPropertyBoolean("PTZ", false);
            $this->RegisterPropertyBoolean("showFPS", false);
            $this->RegisterPropertyBoolean('ShowRecentAlerts', false);
            $this->RegisterPropertyBoolean('EnableCameraControl', false);
            $this->RegisterPropertyBoolean('EnableAlarmEvents', false);
            $this->RegisterPropertyBoolean('OpenHomeAlarmEnabled', false);
            $this->RegisterPropertyInteger('OpenHomeAlarmInstance', 0);
            $this->RegisterPropertyString('OpenHomeAlarmSourceID', '');
            $this->RegisterPropertyBoolean("Debug", false);
            $this->RegisterAttributeString('RecentAlarmEvents', '[]');
        }
        public function ApplyChanges()
        {
            //Never delete this line!
            parent::ApplyChanges();
            $this->SetReceiveDataFilter('');

            $this->RegisterVariableBoolean("isTriggered", $this->Translate("Triggered"), "~Switch", 3);
            $this->RegisterVariableBoolean("isMotion", $this->Translate("Motion"), "~Switch", 2);

            //create variables
            if (!$this->IsIndexCamera()) {
                $this->RegisterVariableBoolean("isAlerting", $this->Translate("Alert"), "~Switch", 1);
                $this->RegisterVariableBoolean("isRecording", $this->Translate("Recording"), "~Switch", 4);
                $this->RegisterVariableBoolean("isOnline", $this->Translate("Online"), "~Switch", 90);
                $this->RegisterVariableBoolean("isEnabled", $this->Translate("Enabled"), "~Switch", 90);
                $this->RegisterVariableBoolean("isPaused", $this->Translate("Pause"), "~Switch", 91);
                $this->RegisterVariableBoolean("isNoSignal", $this->Translate("NoSignal"), "~Switch", 92);

                $this->EnableAction("isEnabled");
                $this->EnableAction("isPaused");
                $this->EnableAction("isTriggered");

                if ($this->ReadPropertyBoolean("PTZ")) {
                    if (!IPS_VariableProfileExists("BlueIris.Preset")) {
                        IPS_CreateVariableProfile("BlueIris.Preset", 1);
                        IPS_SetVariableProfileAssociation("BlueIris.Preset", 101, $this->Translate("PTZ-Preset") . " 1", "", 0x00ff00);
                        IPS_SetVariableProfileAssociation("BlueIris.Preset", 102, $this->Translate("PTZ-Preset") . " 2", "", 0x00ff00);
                        IPS_SetVariableProfileAssociation("BlueIris.Preset", 103, $this->Translate("PTZ-Preset") . " 3", "", 0x00ff00);
                        IPS_SetVariableProfileAssociation("BlueIris.Preset", 104, $this->Translate("PTZ-Preset") . " 4", "", 0x00ff00);
                        IPS_SetVariableProfileAssociation("BlueIris.Preset", 105, $this->Translate("PTZ-Preset") . " 5", "", 0x00ff00);
                        IPS_SetVariableProfileAssociation("BlueIris.Preset", 106, $this->Translate("PTZ-Preset") . " 6", "", 0x00ff00);
                        IPS_SetVariableProfileAssociation("BlueIris.Preset", 107, $this->Translate("PTZ-Preset") . " 7", "", 0x00ff00);
                        IPS_SetVariableProfileAssociation("BlueIris.Preset", 108, $this->Translate("PTZ-Preset") . " 8", "", 0x00ff00);
                        IPS_SetVariableProfileAssociation("BlueIris.Preset", 109, $this->Translate("PTZ-Preset") . " 9", "", 0x00ff00);
                        IPS_SetVariableProfileAssociation("BlueIris.Preset", 110, $this->Translate("PTZ-Preset") . " 10", "", 0x00ff00);
                        IPS_SetVariableProfileAssociation("BlueIris.Preset", 111, $this->Translate("PTZ-Preset") . " 11", "", 0x00ff00);
                        IPS_SetVariableProfileAssociation("BlueIris.Preset", 112, $this->Translate("PTZ-Preset") . " 12", "", 0x00ff00);
                        IPS_SetVariableProfileAssociation("BlueIris.Preset", 113, $this->Translate("PTZ-Preset") . " 13", "", 0x00ff00);
                        IPS_SetVariableProfileAssociation("BlueIris.Preset", 114, $this->Translate("PTZ-Preset") . " 14", "", 0x00ff00);
                        IPS_SetVariableProfileAssociation("BlueIris.Preset", 115, $this->Translate("PTZ-Preset") . " 15", "", 0x00ff00);
                        IPS_SetVariableProfileAssociation("BlueIris.Preset", 116, $this->Translate("PTZ-Preset") . " 16", "", 0x00ff00);
                        IPS_SetVariableProfileAssociation("BlueIris.Preset", 117, $this->Translate("PTZ-Preset") . " 17", "", 0x00ff00);
                        IPS_SetVariableProfileAssociation("BlueIris.Preset", 118, $this->Translate("PTZ-Preset") . " 18", "", 0x00ff00);
                        IPS_SetVariableProfileAssociation("BlueIris.Preset", 119, $this->Translate("PTZ-Preset") . " 19", "", 0x00ff00);
                        IPS_SetVariableProfileAssociation("BlueIris.Preset", 120, $this->Translate("PTZ-Preset") . " 20", "", 0x00ff00);
                    }
                    if (!IPS_VariableProfileExists("BlueIris.Move")) {
                        IPS_CreateVariableProfile("BlueIris.Move", 1);
                        IPS_SetVariableProfileValues("BlueIris.Move", -1, 1, 1);
                    }

                    $this->RegisterVariableInteger("PTZPreset", $this->Translate("PTZ-Preset"), "BlueIris.Preset", 10);
                    $this->RegisterVariableInteger("PTZMoveLeftRight", $this->Translate("PTZ-Move Left/Right"), "BlueIris.Move", 11);
                    $this->RegisterVariableInteger("PTZMoveUPDown", $this->Translate("PTZ-Move UP/Down"), "BlueIris.Move", 12);
                    $this->RegisterVariableInteger("PTZMoveZoom", $this->Translate("PTZ-Move Zoom"), "BlueIris.Move", 13);

                    $this->EnableAction("PTZPreset");
                    $this->EnableAction("PTZMoveLeftRight");
                    $this->EnableAction("PTZMoveUPDown");
                    $this->EnableAction("PTZMoveZoom");

                    if ($this->GetValue("PTZPreset") < 101 || $this->GetValue("PTZPreset") > 120) $this->SetValue("PTZPreset", 101);
                }
            }

            if($this->ReadPropertyBoolean("showFPS")){
                $this->RegisterVariableInteger("FPS",  $this->Translate("FPS"), "", 99);
            }

            $shortName = $this->ReadPropertyString('ShortName');
            if ($this->ReadPropertyBoolean('ShowRecentAlerts') && $shortName !== ''
                && strtolower($shortName) !== 'index' && !str_starts_with($shortName, '@')) {
                $this->RegisterVariableString('RecentAlerts', $this->Translate('Recent alerts'), '~HTMLBox', 100);
            } elseif (@IPS_GetObjectIDByIdent('RecentAlerts', $this->InstanceID) !== false) {
                $this->SetValue('RecentAlerts', '');
            }

            $this->ConfigureCameraControls();
            $this->ConfigureSnapshotAction();
            $this->ConfigureAlarmVariables();
            $this->ConfigureOpenHomeAlarmStatus();
        }

        public function RequestAction($Ident, $Value) {
            switch($Ident) {
                case "PTZPreset":
                    if($Value >= 101 && $Value <= 120){
                        $this->PTZ($Value,0);
                    }
                    $this->SetValue($Ident, $Value);
                    break;
                case "PTZMoveLeftRight":
                    if($Value < 0){
                        $this->PTZ(0,0);
                    }elseif($Value > 0){
                        $this->PTZ(1,0);
                    }
                    $this->SetValue($Ident, 0);
                    break;
                case "PTZMoveUPDown":
                    if($Value > 0){
                        $this->PTZ(2,0);
                    }elseif($Value < 0){
                        $this->PTZ(3,0);
                    }
                    $this->SetValue($Ident, 0);
                    break;
                case "PTZMoveZoom":
                    if($Value > 0){
                        $this->PTZ(5,0);
                    }elseif($Value < 0){
                        $this->PTZ(6,0);
                    }
                    $this->SetValue($Ident, 0);
                    break;
                case "isEnabled":
                case "isPaused":
                    $this->SetValue($Ident, $Value);
                    $this->UpdateCamConfig($Ident, (bool) $Value);
                    break;
                case 'Pause15Minutes':
                    if ($Value !== 1) {
                        throw new InvalidArgumentException($this->Translate('Invalid camera action.'));
                    }
                    $this->ApplyCameraControl(['pause' => true]);
                    break;
                case 'isManRec':
                    if (!is_bool($Value)) {
                        throw new InvalidArgumentException($this->Translate('Invalid camera action.'));
                    }
                    $this->ApplyCameraControl(['manualRecording' => $Value]);
                    break;
                case 'RefreshSnapshot':
                    if ($Value !== 1) {
                        throw new InvalidArgumentException($this->Translate('Invalid camera action.'));
                    }
                    if (!$this->RefreshSnapshot()) {
                        throw new RuntimeException($this->Translate('Could not fetch or save the snapshot.'));
                    }
                    break;
                case "isTriggered":
                    $this->SetValue($Ident, $Value);
                    if($Value){
                        $this->Trigger();
                        if ($this->ReadPropertyBoolean("Debug")) {
                            $this->SendDebug(__FUNCTION__, "Aufnahme angefordert", 0);
                        }
                    }
                    break;
                default:
                    throw new Exception("Invalid Ident");
            }
        }
        public function ReceiveData($JSONString)
        {
            $message = DataMessage::decode($JSONString, DataMessage::CAMERA_UPDATE);
            $shortName = $this->ReadPropertyString("ShortName");
            if (
                $shortName === ""
                || !is_array($message['payload'] ?? null)
            ) {
                return;
            }

            if ($message['cmd'] === 'CamList' && ($message['sname'] ?? null) === $shortName) {
                $this->UpdateConfig($message['payload']);
            } elseif ($message['cmd'] === 'AlarmEvent' && ($message['sname'] ?? null) === $shortName && $this->AlarmEventsEnabled()) {
                return $this->PublishAlarmEvent($message['payload'], $shortName);
            } elseif ($message['cmd'] === 'RecentAlerts' && is_string($message['sname'] ?? null)
                && strcasecmp($message['sname'], $shortName) === 0
                && $this->ReadPropertyBoolean('ShowRecentAlerts')
                && @IPS_GetObjectIDByIdent('RecentAlerts', $this->InstanceID) !== false) {
                $this->ShowRecentAlerts($message['payload']);
            }
        }

        private function AlarmEventsEnabled(): bool
        {
            return $this->ReadPropertyBoolean('EnableAlarmEvents') && $this->HasCameraShortName($this->ReadPropertyString('ShortName'));
        }

        private function ConfigureAlarmVariables(): void
        {
            $enabled = $this->AlarmEventsEnabled();
            if ($enabled) {
                $this->RegisterVariableInteger('AlertEventTime', $this->Translate('Alarm time'), '~UnixTimestamp', 101);
                $this->RegisterVariableString('AlertEventCamera', $this->Translate('Alarm camera'), '', 102);
                $this->RegisterVariableString('AlertEventTrigger', $this->Translate('Alarm trigger'), '', 103);
                $this->RegisterVariableString('AlertEventAIResult', $this->Translate('Alarm AI result'), '', 104);
                $this->RegisterVariableString('AlertEvent', $this->Translate('Alarm event'), '', 105);
            }
            foreach (['AlertEventTime', 'AlertEventCamera', 'AlertEventTrigger', 'AlertEventAIResult', 'AlertEvent'] as $ident) {
                $id = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
                if ($id !== false) {
                    IPS_SetHidden($id, !$enabled);
                }
            }
        }

        private function PublishAlarmEvent(array $event, string $shortName): string
        {
            if (($event['camera'] ?? null) !== $shortName || !is_int($event['timestamp'] ?? null)
                || !is_string($event['id'] ?? null) || !is_string($event['time'] ?? null)
                || !is_string($event['trigger'] ?? null) || !is_string($event['aiResult'] ?? null)) {
                return '';
            }
            $lock = 'BlueIris.AlarmEvent.' . $this->InstanceID;
            if (!IPS_SemaphoreEnter($lock, 1000)) {
                return 'alarm-retry';
            }

            try {
                $key = hash('sha256', $shortName . "\0" . $event['id'] . "\0" . $event['time']);
                $recent = json_decode($this->ReadAttributeString('RecentAlarmEvents'), true);
                $recent = is_array($recent) ? $recent : [];
                if (in_array($key, $recent, true)) {
                    return 'alarm-accepted';
                }

                $values = [
                    'AlertEventTime' => $event['timestamp'],
                    'AlertEventCamera' => $shortName,
                    'AlertEventTrigger' => $event['trigger'],
                    'AlertEventAIResult' => $event['aiResult'],
                    // Automations receive a complete payload even when another alarm arrives immediately afterwards.
                    'AlertEvent' => json_encode($event, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
                ];
                foreach ($values as $ident => $value) {
                    if ($this->SetValue($ident, $value) === false) {
                        return 'alarm-retry';
                    }
                }
                $recent[] = $key;
                $this->WriteAttributeString('RecentAlarmEvents', json_encode(array_slice($recent, -128), JSON_THROW_ON_ERROR));
            } finally {
                IPS_SemaphoreLeave($lock);
            }

            $this->ForwardAlarmToOpenHomeAlarm($key, $event['timestamp']);
            return 'alarm-accepted';
        }

        public function CheckOpenHomeAlarmConnection(): string
        {
            if (!$this->ReadPropertyBoolean('OpenHomeAlarmEnabled')) {
                return $this->Translate('OpenHomeAlarm forwarding is disabled.');
            }
            if (!$this->AlarmEventsEnabled()) {
                return $this->Translate('Enable alarm events for this camera first.');
            }
            return $this->OpenHomeAlarmStatusText(OpenHomeAlarmLink::check(
                $this->ReadPropertyInteger('OpenHomeAlarmInstance'),
                trim($this->ReadPropertyString('OpenHomeAlarmSourceID'))
            ));
        }

        private function ConfigureOpenHomeAlarmStatus(): void
        {
            $enabled = $this->ReadPropertyBoolean('OpenHomeAlarmEnabled') && $this->AlarmEventsEnabled();
            if ($enabled) {
                $this->RegisterVariableString('OpenHomeAlarmStatus', $this->Translate('Last OpenHomeAlarm delivery'), '', 106);
            }
            $id = @IPS_GetObjectIDByIdent('OpenHomeAlarmStatus', $this->InstanceID);
            if ($id !== false) {
                IPS_SetHidden($id, !$enabled);
            }
        }

        private function ForwardAlarmToOpenHomeAlarm(string $eventKey, int $occurredAt): void
        {
            if (!$this->ReadPropertyBoolean('OpenHomeAlarmEnabled')) {
                return;
            }
            $gateway = IPS_GetInstance($this->InstanceID)['ConnectionID'];
            $status = OpenHomeAlarmLink::send(
                $this->ReadPropertyInteger('OpenHomeAlarmInstance'),
                trim($this->ReadPropertyString('OpenHomeAlarmSourceID')),
                'blueiris.' . $gateway . '.' . $eventKey,
                $occurredAt
            );
            if (@IPS_GetObjectIDByIdent('OpenHomeAlarmStatus', $this->InstanceID) !== false) {
                $this->SetValue('OpenHomeAlarmStatus', $this->OpenHomeAlarmStatusText($status));
            }
        }

        private function OpenHomeAlarmStatusText(string $status): string
        {
            return $this->Translate(match ($status) {
                'ready' => 'The selected OpenHomeAlarm source is ready.',
                'source_invalid' => 'Enter a valid OpenHomeAlarm source ID.',
                'target_missing' => 'Select an OpenHomeAlarm instance.',
                'api_unavailable' => 'The OpenHomeAlarm alarm event API is unavailable.',
                'api_incompatible' => 'The OpenHomeAlarm alarm event API is incompatible.',
                'api_disabled' => 'The external alarm event API is disabled in OpenHomeAlarm.',
                'source_disabled' => 'The selected source is disabled in OpenHomeAlarm.',
                'source_unknown' => 'The source ID is not configured in OpenHomeAlarm.',
                'accepted' => 'OpenHomeAlarm accepted the alarm.',
                'duplicate' => 'OpenHomeAlarm already processed this event.',
                'already_in_alarm' => 'The OpenHomeAlarm area was already in alarm.',
                'partition_not_armed' => 'The OpenHomeAlarm area was not armed.',
                'mode_not_allowed' => 'The source is not enabled for the active arming mode.',
                default => 'OpenHomeAlarm could not process the alarm.'
            });
        }

        private function ShowRecentAlerts(array $alerts): void
        {
            $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html = '';
            foreach (array_slice($alerts, 0, 3) as $alert) {
                if (!is_int($alert['date'] ?? null) || !is_string($alert['preview'] ?? null)
                    || !is_string($alert['memo'] ?? null) || !is_string($alert['link'] ?? null)) {
                    continue;
                }
                $when = date('Y-m-d H:i:s', $alert['date']);
                $html .= '<article style="padding:0.6em 0"><strong>' . $when . '</strong><br>';
                if ($alert['preview'] !== '') {
                    $html .= '<img style="display:block;max-width:100%;height:auto" width="240" alt="'
                        . $escape($this->Translate('Alert preview')) . '" src="data:image/jpeg;base64,' . $escape($alert['preview']) . '">';
                } else {
                    $html .= $escape($this->Translate('Preview unavailable')) . '<br>';
                }
                $html .= $escape($alert['memo'] !== ''
                    ? sprintf($this->Translate('AI result: %s'), $alert['memo'])
                    : $this->Translate('No AI result')) . '<br>';
                if (preg_match('~^https?://[^/?#@]+/ui3\.htm\?rec=[0-9]+(?:-[0-9]+)?$~D', $alert['link']) === 1) {
                    $html .= '<a href="' . $escape($alert['link']) . '" target="_blank" rel="noopener noreferrer">'
                        . $escape($this->Translate('Open clip in Blue Iris')) . '</a>';
                }
                $html .= '</article>';
            }
            $html = $html !== '' ? $html : '<p>' . $escape($this->Translate('No recent alerts')) . '</p>';
            if ($this->GetValue('RecentAlerts') !== $html) {
                $this->SetValue('RecentAlerts', $html);
            }
        }

        private function IsIndexCamera(): bool
        {
            return in_array($this->ReadPropertyString("ShortName"), ["Index", "@Index"], true);
        }

        private function CameraControlsEnabled(): bool
        {
            $shortName = $this->ReadPropertyString('ShortName');
            return $this->ReadPropertyBoolean('EnableCameraControl') && $shortName !== ''
                && strcasecmp($shortName, 'index') !== 0 && !str_starts_with($shortName, '@');
        }

        private function ConfigureSnapshotAction(): void
        {
            $available = $this->HasCameraShortName($this->ReadPropertyString('ShortName'));
            if ($available) {
                $profile = 'BlueIris.RefreshSnapshot';
                if (!IPS_VariableProfileExists($profile)) {
                    IPS_CreateVariableProfile($profile, 1);
                    IPS_SetVariableProfileAssociation($profile, 1, $this->Translate('Fetch snapshot'), '', -1);
                }
                $this->RegisterVariableInteger('RefreshSnapshot', $this->Translate('Snapshot'), $profile, 95);
                $this->EnableAction('RefreshSnapshot');
            }
            $id = @IPS_GetObjectIDByIdent('RefreshSnapshot', $this->InstanceID);
            if ($id !== false) {
                if (!$available) {
                    $this->DisableAction('RefreshSnapshot');
                }
                IPS_SetHidden($id, !$available);
            }
        }

        private function HasCameraShortName(string $shortName): bool
        {
            return !in_array($shortName, ['', '.', '..'], true) && strcasecmp($shortName, 'index') !== 0
                && !str_starts_with($shortName, '@');
        }

        private function ConfigureCameraControls(): void
        {
            $enabled = $this->CameraControlsEnabled();
            if ($enabled) {
                $profile = 'BlueIris.Pause15Minutes';
                if (!IPS_VariableProfileExists($profile)) {
                    IPS_CreateVariableProfile($profile, 1);
                    IPS_SetVariableProfileAssociation($profile, 1, $this->Translate('Pause for 15 minutes'), '', -1);
                }
                $this->RegisterVariableInteger('Pause15Minutes', $this->Translate('Timed pause'), $profile, 93);
                $this->RegisterVariableBoolean('isManRec', $this->Translate('Manual recording'), '~Switch', 94);
            }

            foreach (['Pause15Minutes', 'isManRec'] as $ident) {
                $id = @$this->GetIDForIdent($ident);
                if (!$id) {
                    continue;
                }
                if ($enabled) {
                    $this->EnableAction($ident);
                } else {
                    $this->DisableAction($ident);
                }
                IPS_SetHidden($id, !$enabled);
            }
        }

        private function ApplyCameraControl(array $action): void
        {
            if (!$this->CameraControlsEnabled()) {
                throw new RuntimeException($this->Translate('Additional camera controls are disabled.'));
            }

            $response = $this->SendDataToParent(DataMessage::encode(DataMessage::CAMERA_REQUEST, [
                'cmd' => 'SetCameraControl',
                'data' => ['camera' => $this->ReadPropertyString('ShortName')] + $action
            ]));
            $result = is_string($response) ? json_decode($response, true) : null;
            if (is_array($result['state'] ?? null)) {
                $this->UpdateConfig($result['state']);
            }
            if (($result['confirmed'] ?? false) !== true) {
                throw new RuntimeException($this->Translate(($result['alreadyPaused'] ?? false)
                    ? 'The camera is already paused. End the pause before starting a new timed pause.'
                    : 'Blue Iris could not confirm the camera action.'));
            }
        }

        private function UpdateConfig(array $config): void
        {
            $idents = ['isMotion', 'isTriggered'];
            if (!$this->IsIndexCamera()) {
                $idents = array_merge($idents, ['isEnabled', 'isAlerting', 'isRecording', 'isOnline', 'isPaused', 'isNoSignal']);
            }
            if ($this->CameraControlsEnabled() && !is_array($config['group'] ?? null)) {
                $idents[] = 'isManRec';
            }

            foreach ($idents as $ident) {
                $value = $config[$ident] ?? null;
                if (is_bool($value) || in_array($value, [0, 1, '0', '1'], true)) {
                    $this->SetValue($ident, (bool) $value);
                }
            }

            if ($this->ReadPropertyBoolean("showFPS") && is_numeric($config['FPS'] ?? null)) {
                $this->SetValue("FPS", (int) $config['FPS']);
            }
        }

        private function UpdateCamConfig(string $ident, bool $value): void
        {
            // Updating the enabled state must not turn a running timed pause into an indefinite one.
            if ($ident === 'isEnabled') {
                $this->CamConfig(null, $value);
            } else {
                $this->CamConfig(null, null, $value ? -1 : 0);
            }
            if ($this->ReadPropertyBoolean('Debug')) {
                $this->SendDebug(__FUNCTION__, 'Kamerakonfiguration angefordert', 0);
            }
        }

        public function CamConfig(?bool $reset = null, ?bool $enable = null, ?int $pause = null, ?bool $motion = null, ?bool $schedule = null, ?bool $ptzcycle = null, ?bool $ptzevents = null, ?int $alerts = null, ?int $record = null){
            $camera = $this->ReadPropertyString("ShortName");

            $data = array();
            $data["camera"] = $camera;
            if(!is_null($reset)) $data["reset"] = $reset;
            if(!is_null($enable)) $data["enable"] = $enable;
            if(!is_null($pause)) $data["pause"] = $pause;
            if(!is_null($motion)) $data["motion"] = $motion;
            if(!is_null($schedule)) $data["schedule"] = $schedule;
            if(!is_null($ptzcycle)) $data["ptzcycle"] = $ptzcycle;
            if(!is_null($ptzevents)) $data["ptzevents"] = $ptzevents;
            if(!is_null($alerts)) $data["alerts"] = $alerts;
            if(!is_null($record)) $data["record"] = $record;

            $sendData = array("cmd" => "CamConfig", "cam" => $camera, "data" => $data);
            return $this->SendDataToParent(DataMessage::encode(DataMessage::CAMERA_REQUEST, $sendData));
        }

        public function AlertList(?int $startdate = null, ?bool $reset = null){
            $data = array();
            $data["camera"] = $this->ReadPropertyString("ShortName");
            if(is_null($startdate)) $startdate = 0;
            if(is_null($reset)) $reset = false;

            $data["startdate"] = $startdate;
            $data["reset"] = $reset;

            $sendData = array("cmd" => "AlertList", "data" => $data);
            return $this->SendDataToParent(DataMessage::encode(DataMessage::CAMERA_REQUEST, $sendData));
        }
        public function ClipList(?int $startdate = null, ?int $enddate = null, ?bool $tiles = null){
            $data = array();
            $data["camera"] = $this->ReadPropertyString("ShortName");
            if(is_null($startdate)) $startdate = 0;
            if(is_null($enddate)) $enddate = time();
            if(is_null($tiles)) $tiles = false;

            $data["startdate"] = $startdate;
            $data["enddate"] = $enddate;
            $data["tiles"] = $tiles;

            $sendData = array("cmd" => "ClipList","data" => $data);
            return $this->SendDataToParent(DataMessage::encode(DataMessage::CAMERA_REQUEST, $sendData));
        }
        public function PTZ(int $button = 4, ?int $updown = null){
            $data = array();
            $data["camera"] = $this->ReadPropertyString("ShortName");
            $data["button"] = $button;
            $data["updown"] = $updown ?? 0;

            $sendData = array("cmd" => "PTZ", "data" => $data);
            return $this->SendDataToParent(DataMessage::encode(DataMessage::CAMERA_REQUEST, $sendData));
        }
        public function Trigger(){
            $data = array();
            $data["camera"] = $this->ReadPropertyString("ShortName");

            $sendData = array("cmd" => "Trigger", "data" => $data);
            return $this->SendDataToParent(DataMessage::encode(DataMessage::CAMERA_REQUEST, $sendData));
        }

        public function CreateMediaFile()
        {
            $this->ApplyStreamMedia(true);
        }

        public function UpdateMediaFile(): bool
        {
            return $this->ApplyStreamMedia(false);
        }

        public function RefreshSnapshot(): bool
        {
            $shortName = $this->ReadPropertyString('ShortName');
            $lock = 'BlueIris.Snapshot.' . $this->InstanceID;
            if (!$this->HasCameraShortName($shortName) || !IPS_SemaphoreEnter($lock, 1000)) {
                return false;
            }

            try {
                $jpeg = $this->SendDataToParent(DataMessage::encode(DataMessage::CAMERA_REQUEST, [
                    'cmd' => 'GetSnapshot', 'data' => ['camera' => $shortName]
                ]));
                return is_string($jpeg) && $jpeg !== '' && $this->ReadPropertyString('ShortName') === $shortName
                    && SnapshotMedia::save($this->InstanceID, $this->Translate('Snapshot'), $jpeg);
            } finally {
                IPS_SemaphoreLeave($lock);
            }
        }

        private function ApplyStreamMedia(bool $create): bool
        {
            $shortName = $this->ReadPropertyString("ShortName");
            if ($shortName === '') {
                return false;
            }

            $response = $this->SendDataToParent(DataMessage::encode(DataMessage::CAMERA_REQUEST, ['cmd' => 'GetLink']));
            $connection = is_string($response) ? json_decode($response, true) : null;
            return is_array($connection) && StreamMedia::apply($this->InstanceID, $shortName, $connection, $create);
        }
    }
