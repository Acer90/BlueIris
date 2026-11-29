<?php

    require_once __DIR__ . '/../libs/DataMessage.php';

    use BlueIris\DataMessage;

    // Klassendefinition
    class SymconBlueIrisSystem extends IPSModule {
        public function __construct(int $InstanceID) {
            parent::__construct($InstanceID);
        }

        public function Create() {
            parent::Create();

            $this->ConnectParent("{E138AFDC-D1E0-B462-A5E5-AF24F57D4686}");

            // Modul-Eigenschaftserstellung
            $this->RegisterPropertyBoolean("GetClips", false);
            $this->RegisterPropertyBoolean("GetAlerts", false);
            $this->RegisterPropertyBoolean("GetLog", false);
            $this->RegisterPropertyBoolean('EnableProfileControl', false);

            $this->RegisterPropertyInteger("Interval", 60);

            $this->RegisterTimer("SyncData", 0, 'SymconBlueIrisSystem_SyncData($_IPS[\'TARGET\']);');
        }

        public function ApplyChanges()
        {
            //Never delete this line!
            parent::ApplyChanges();

            if (!IPS_VariableProfileExists("BlueIris.Mb")){
                IPS_CreateVariableProfile("BlueIris.Mb", 2);
                IPS_SetVariableProfileDigits("BlueIris.Mb", 1);
                IPS_SetVariableProfileText("BlueIris.Mb", "", " MByte");
            }

            if (!IPS_VariableProfileExists("BlueIris.Profil")) {
                IPS_CreateVariableProfile("BlueIris.Profil", 1);
                IPS_SetVariableProfileAssociation("BlueIris.Profil", 0,  $this->Translate("Inactive"), "", 0xff0000);
                IPS_SetVariableProfileAssociation("BlueIris.Profil", 1, $this->Translate("Profile"). " 1", "", 0x00ff00);
                IPS_SetVariableProfileAssociation("BlueIris.Profil", 2, $this->Translate("Profile"). " 2", "", 0x00ff00);
                IPS_SetVariableProfileAssociation("BlueIris.Profil", 3, $this->Translate("Profile"). " 3", "", 0x00ff00);
                IPS_SetVariableProfileAssociation("BlueIris.Profil", 4, $this->Translate("Profile"). " 4", "", 0x00ff00);
                IPS_SetVariableProfileAssociation("BlueIris.Profil", 5, $this->Translate("Profile"). " 5", "", 0x00ff00);
                IPS_SetVariableProfileAssociation("BlueIris.Profil", 6, $this->Translate("Profile"). " 6", "", 0x00ff00);
                IPS_SetVariableProfileAssociation("BlueIris.Profil", 7, $this->Translate("Profile"). " 7", "", 0x00ff00);
            }

            $this->RegisterVariableInteger("Profile",  $this->Translate("Profile"), "BlueIris.Profil", 1);
            $this->RegisterVariableInteger("CPU",  $this->Translate("CPU"), "~Intensity.100", 2);
            $this->RegisterVariableFloat("Mem",  $this->Translate("Memory"), "BlueIris.Mb", 3);
            $this->RegisterVariableString("Uptime",  $this->Translate("Uptime"), "", 4);
            $this->RegisterVariableString("Schedule",  $this->Translate("Schedule"), "", 4);
            $this->RegisterVariableInteger('LastSuccessfulConnection', $this->Translate('Last successful connection'), '~UnixTimestamp', 5);
            $this->RegisterVariableString('CamerasWithoutSignal', $this->Translate('Cameras without signal'), '', 6);
            $this->RegisterVariableInteger('Warnings', $this->Translate('Blue Iris warnings'), '', 7);
            $this->RegisterVariableString('StorageStatus', $this->Translate('Storage status'), '', 8);
            if (!IPS_VariableProfileExists('BlueIris.ProfileMode')) {
                IPS_CreateVariableProfile('BlueIris.ProfileMode', 1);
                foreach ([-1 => 'Unknown', 0 => 'Schedule', 1 => 'Hold', 2 => 'Temporary'] as $value => $caption) {
                    IPS_SetVariableProfileAssociation('BlueIris.ProfileMode', $value, $this->Translate($caption), '', -1);
                }
            }
            $newProfileMode = @IPS_GetObjectIDByIdent('ProfileMode', $this->InstanceID) === false;
            $this->RegisterVariableString('ProfileName', $this->Translate('Active profile name'), '', 9);
            $this->RegisterVariableInteger('ProfileMode', $this->Translate('Profile mode'), 'BlueIris.ProfileMode', 10);
            if ($newProfileMode) {
                $this->SetValue('ProfileMode', -1);
            }

            if($this->ReadPropertyBoolean("GetClips")){
                $this->RegisterVariableString("Clips",  $this->Translate("Clips"), "", 11);
            }

            if($this->ReadPropertyBoolean("GetAlerts")){
                $this->RegisterVariableString("Alerts",  $this->Translate("Alerts"), "", 12);
            }

            if($this->ReadPropertyBoolean("GetLog")){
                $this->RegisterVariableString("Log",  $this->Translate("Logs"), "", 13);
            }

            foreach (['Profile', 'ProfileMode'] as $ident) {
                if ($this->ReadPropertyBoolean('EnableProfileControl')) {
                    $this->EnableAction($ident);
                } else {
                    $this->DisableAction($ident);
                }
            }

            if($this->ReadPropertyBoolean("GetClips") || $this->ReadPropertyBoolean("GetAlerts") || $this->ReadPropertyBoolean("GetLog")){
                $this->SetTimerInterval("SyncData", max(0, $this->ReadPropertyInteger("Interval")) * 1000);
            }else{
                //timer daktivieren wenn alle 3 Schaltflächen False sind!
                $this->SetTimerInterval("SyncData", 0);
            }

            $this->SetStatus(102);
        }

        public function RequestAction($Ident, $Value) {
            switch($Ident) {
                case 'Profile':
                case 'ProfileMode':
                    if (!is_int($Value) || $Value < 0
                        || !($Ident === 'Profile' ? $this->SetProfileMode(2, $Value) : $this->SetProfileMode($Value))) {
                        throw new RuntimeException($this->Translate('Profile change could not be confirmed.'));
                    }
                    break;
                default:
                    throw new Exception("Invalid Ident");
            }
        }

        public function GetConfigurationForm(): string
        {
            $form = json_decode(file_get_contents(__DIR__ . '/form.json'), true, 512, JSON_THROW_ON_ERROR);
            if (!$this->ReadPropertyBoolean('EnableProfileControl')) {
                $form['actions'] = [];
            } else {
                $names = $this->ProfileNames();
                foreach ($form['actions'] as &$action) {
                    if (($action['name'] ?? null) === 'TargetProfile') {
                        foreach ($names as $profile => $name) {
                            $action['options'][] = ['caption' => $name, 'value' => $profile];
                        }
                        $active = $this->GetValue('Profile');
                        $action['value'] = isset($names[$active]) ? $active : 0;
                    }
                }
                unset($action);
            }
            return json_encode($form, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        }

        public function SetProfileMode(int $mode, int $profile = -1): bool
        {
            if (!$this->ReadPropertyBoolean('EnableProfileControl') || $mode < 0 || $mode > 2 || $profile < -1 || $profile > 7) {
                return false;
            }
            $response = $this->SendDataToParent(DataMessage::encode(DataMessage::SYSTEM_REQUEST, [
                'cmd' => 'SetProfileMode', 'data' => ['mode' => $mode, 'profile' => $profile === -1 ? null : $profile]
            ]));
            $result = is_string($response) ? json_decode($response, true) : null;
            if (is_array($result['state'] ?? null)) {
                $this->UpdateProfileStatus($result['state']);
            }
            return ($result['confirmed'] ?? false) === true;
        }

        private function ProfileNames(): array
        {
            $names = json_decode($this->GetBuffer('ProfileNames'), true) ?? [];
            foreach (range(0, 7) as $profile) {
                $names[$profile] ??= $profile === 0 ? $this->Translate('Inactive') : $this->Translate('Profile') . ' ' . $profile;
            }
            ksort($names);
            return $names;
        }

        private function UpdateProfileStatus(array $status): void
        {
            $sampleTime = $status['profileSampleTime'] ?? null;
            if (is_numeric($sampleTime)) {
                if ((float) $sampleTime < (float) $this->GetBuffer('ProfileSampleTime')) {
                    return;
                }
                $this->SetBuffer('ProfileSampleTime', (string) $sampleTime);
            }
            if (is_numeric($status['profile'] ?? null)) {
                $this->SetValue('Profile', (int) $status['profile']);
            }
            if (@IPS_GetObjectIDByIdent('ProfileMode', $this->InstanceID) === false) {
                return;
            }
            if (is_array($status['profileNames'] ?? null)) {
                $this->SetBuffer('ProfileNames', json_encode($status['profileNames'], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
            }
            $names = $this->ProfileNames();
            $this->SetValue('ProfileName', $names[$this->GetValue('Profile')] ?? '');
            $mode = $status['lock'] ?? null;
            if (in_array($mode, [0, 1, 2, '0', '1', '2'], true)) {
                $this->SetValue('ProfileMode', (int) $mode);
            }
        }

        public function ReceiveData($JSONString)
        {
            $message = DataMessage::decode($JSONString, DataMessage::SYSTEM_UPDATE);
            $payload = $message['payload'] ?? null;
            if (!is_array($payload)) {
                return;
            }

            if ($message['cmd'] === 'CameraSignal') {
                if (@IPS_GetObjectIDByIdent('CamerasWithoutSignal', $this->InstanceID) !== false
                    && array_filter($payload, static fn ($name): bool => !is_string($name) || $name === '') === []) {
                    $this->SetValue('CamerasWithoutSignal', $payload === [] ? $this->Translate('None') : implode(', ', $payload));
                }
                return;
            }

            if ($message['cmd'] !== 'Status' || $payload === []) {
                return;
            }

            $status = $payload;
            $this->UpdateProfileStatus($status);
            if (is_numeric($status['cpu'] ?? null)) {
                $this->SetValue("CPU", (int) $status['cpu']);
            }
            if (is_numeric($status['ram'] ?? null)) {
                $this->SetValue("Mem", $status['ram'] / 1024 / 1024);
            }
            if (is_string($status['uptime'] ?? null)) {
                $this->SetValue("Uptime", $status['uptime']);
            }
            if (is_string($status['schedule'] ?? null)) {
                $this->SetValue("Schedule", $status['schedule']);
            }

            // During a module update existing instances may receive status before ApplyChanges registers new variables.
            if (@IPS_GetObjectIDByIdent('LastSuccessfulConnection', $this->InstanceID) === false) {
                return;
            }

            $warnings = $status['warnings'] ?? null;
            if (is_int($warnings) || is_string($warnings)) {
                $count = filter_var($warnings, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
                if ($count !== false) {
                    $this->SetValue('Warnings', $count);
                }
            }

            if (is_array($status['disks'] ?? null)) {
                $storage = $this->FormatStorageStatus($status['disks']);
                if ($storage !== null) {
                    $this->SetValue('StorageStatus', $storage);
                }
            }
            $this->SetValue('LastSuccessfulConnection', time());
        }

        private function FormatStorageStatus(array $disks): ?string
        {
            if ($disks === []) {
                return $this->Translate('No storage reported');
            }

            $lines = [];
            foreach ($disks as $disk) {
                $name = $disk['disk'] ?? null;
                if (!is_string($name) || trim($name) === '') {
                    continue;
                }

                $values = [$disk['free'] ?? null, $disk['total'] ?? null, $disk['used'] ?? null, $disk['allocated'] ?? null];
                if (array_filter($values, static fn ($value): bool => !is_numeric($value) || !is_finite((float) $value) || $value < 0) !== []) {
                    continue;
                }

                // Blue Iris 6 reports these sizes in MiB. The allocation includes space already used by Blue Iris.
                [$free, $total, $used, $allocated] = array_map(static fn ($size): float => $size / 1024, $values);
                $line = sprintf(
                    $this->Translate('%s: %.1F GiB free of %.1F GiB, %.1F GiB used by Blue Iris, %.1F GiB allocated'),
                    rtrim(trim($name), ':\\/'), $free, $total, $used, $allocated
                );
                $overallocation = $allocated - $used - $free;
                if ($overallocation > 0) {
                    $line .= sprintf($this->Translate(' | overallocated by %.1F GiB'), $overallocation);
                }
                $lines[] = $line;
            }

            return $lines === [] ? null : implode("\n", $lines);
        }

        public function AlertList(?int $startdate = null, ?bool $reset = null){
            $data = array();
            $data["camera"] = "index";
            if(is_null($startdate)) $startdate = 0;
            if(is_null($reset)) $reset = false;

            $data["startdate"] = $startdate;
            $data["reset"] = $reset;

            $sendData = array("cmd" => "AlertList", "data" => $data);
            return $this->SendDataToParent(DataMessage::encode(DataMessage::SYSTEM_REQUEST, $sendData));
        }
        public function ClipList(?int $startdate = null, ?int $enddate = null, ?bool $tiles = null){
            $data = array();
            $data["camera"] = "index";
            if(is_null($startdate)) $startdate = 0;
            if(is_null($enddate)) $enddate = time();
            if(is_null($tiles)) $tiles = false;

            $data["startdate"] = $startdate;
            $data["enddate"] = $enddate;
            $data["tiles"] = $tiles;

            $sendData = array("cmd" => "ClipList","data" => $data);
            return $this->SendDataToParent(DataMessage::encode(DataMessage::SYSTEM_REQUEST, $sendData));
        }
        public function Status(?int $signal = null, ?int $profil = null, ?string $dio = null, ?string $play = null){
            $data = array();

            if(!is_null($profil)) $data["profile"] = $profil;
            if(!is_null($signal)) $data["signal"] = $signal;
            if(!is_null($dio)) $data["dio"] = $dio;
            if(!is_null($play)) $data["play"] = $play;

            $sendData = array("cmd" => "Status","data" => $data);
            return $this->SendDataToParent(DataMessage::encode(DataMessage::SYSTEM_REQUEST, $sendData));
        }
        public function Log(){
            $sendData = array("cmd" => "Log");
            return $this->SendDataToParent(DataMessage::encode(DataMessage::SYSTEM_REQUEST, $sendData));
        }
        public function SysConfig(?bool $archive = null, ?bool $schedule = null){
            $data = array();
            $data["camera"] = "index";
            if(!is_null($archive)) $data["archive"] = $archive;
            if(!is_null($schedule)) $data["schedule"] = $schedule;

            $sendData = array("cmd" => "SysConfig", "data" => $data);
            return $this->SendDataToParent(DataMessage::encode(DataMessage::SYSTEM_REQUEST, $sendData));
        }

        public function SyncData(){
            if($this->ReadPropertyBoolean("GetClips")){
                $this->SetValue("Clips", $this->ClipList());
            }

            if($this->ReadPropertyBoolean("GetAlerts")){
                $this->SetValue("Alerts", $this->AlertList());
            }

            if($this->ReadPropertyBoolean("GetLog")){
                $this->SetValue("Log", $this->Log());
            }
        }
    }
