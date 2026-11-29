<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$stubRoot = getenv('SYMCON_STUBS_ROOT')
    ?: (is_file(__DIR__ . '/stubs/autoload.php') ? __DIR__ . '/stubs' : dirname($root) . '/Symcon_ModuleCI/tests/stubs');
if (!is_file($stubRoot . '/autoload.php')) {
    throw new RuntimeException('Set SYMCON_STUBS_ROOT to a checkout of symcon/SymconStubs.');
}

require_once $stubRoot . '/autoload.php';
require_once __DIR__ . '/stream-media.php';

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool
{
    if ((error_reporting() & $severity) === 0) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});
error_reporting(E_ALL);

function check($expected, $actual, string $context): void
{
    if ($actual !== $expected) {
        throw new RuntimeException($context . ': expected ' . var_export($expected, true) . ', received ' . var_export($actual, true));
    }
}

function value(int $instance, string $ident)
{
    return GetValue(IPS_GetObjectIDByIdent($ident, $instance));
}

function formValues(int $configurator): array
{
    $form = IPS\InstanceManager::getInstanceInterface($configurator)->GetConfigurationForm();
    return json_decode($form, true, 512, JSON_THROW_ON_ERROR)['elements'][0]['values'];
}

function mediaID(int $camera)
{
    return IPS_GetObjectIDByIdent('Stream', $camera);
}

IPS\Kernel::reset();
IPS_CreateVariableProfile('~Switch', 0);
IPS_CreateVariableProfile('~Intensity.100', 1);
IPS_CreateVariableProfile('~UnixTimestamp', 1);
IPS_CreateVariableProfile('~HTMLBox', 3);
IPS\ModuleLoader::loadLibrary($root . '/library.json');

class TimedBlueIrisGateway extends BlueIrisGateway
{
    public array $formUpdates = [];
    public bool $formAvailable = true;

    protected function getTime()
    {
        return 0;
    }

    protected function UpdateFormField($Field, $Parameter, $Value): bool
    {
        if (!$this->formAvailable) {
            return false;
        }
        $this->formUpdates[$Field][$Parameter] = $Value;
        return true;
    }
}

class TimedBlueIrisSystem extends SymconBlueIrisSystem
{
    protected function getTime()
    {
        return 0;
    }
}

// The official stubs require modules under test to supply a clock.
$moduleRegistry = new ReflectionProperty(IPS\ModuleLoader::class, 'modules');
$modules = $moduleRegistry->getValue();
$modules['{E138AFDC-D1E0-B462-A5E5-AF24F57D4686}']['Class'] = TimedBlueIrisGateway::class;
$modules['{CDFC7E83-C425-E923-9B6F-ECB22F3DFCC9}']['Class'] = TimedBlueIrisSystem::class;
$moduleRegistry->setValue(null, $modules);

$fixtureRouter = __DIR__ . '/blue-iris-fixture.php';
$profileStateFile = tempnam(sys_get_temp_dir(), 'blueiris-profile-');
file_put_contents($profileStateFile, '{"profile":1,"lock":0,"writes":0}');
putenv('BLUEIRIS_PROFILE_FIXTURE_STATE=' . $profileStateFile);
$socket = stream_socket_server('tcp://127.0.0.1:0');
if ($socket === false) {
    throw new RuntimeException('Could not reserve a local fixture port.');
}
$address = stream_socket_get_name($socket, false);
fclose($socket);
$port = (int) substr(strrchr($address, ':'), 1);
$discard = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
$fixture = proc_open(
    [PHP_BINARY, '-S', $address, $fixtureRouter],
    [0 => ['file', $discard, 'r'], 1 => ['file', $discard, 'a'], 2 => ['file', $discard, 'a']],
    $pipes,
    __DIR__
);
if (!is_resource($fixture)) {
    throw new RuntimeException('Could not start the Blue Iris fixture.');
}

try {
    $ready = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $connection = @fsockopen('127.0.0.1', $port, $errorCode, $errorMessage, 0.1);
        if ($connection !== false) {
            fclose($connection);
            $ready = true;
            break;
        }
        usleep(20_000);
    }
    check(true, $ready, 'Loopback fixture is listening');

    $gatewayModule = '{E138AFDC-D1E0-B462-A5E5-AF24F57D4686}';
    $cameraModule = '{5308D185-A3D2-42D0-B6CE-E9D3080CE184}';
    $systemModule = '{CDFC7E83-C425-E923-9B6F-ECB22F3DFCC9}';
    $configuratorModule = '{3B880DC9-B669-B9A1-A08B-AFE7CF6D9BD9}';
    $gateway = IPS_CreateInstance($gatewayModule);
    $otherGateway = IPS_CreateInstance($gatewayModule);
    $gatewayInterface = IPS\InstanceManager::getInstanceInterface($gateway);
    $timer = new ReflectionMethod(IPSModule::class, 'GetTimerInterval');
    check(104, IPS_GetInstance($gateway)['InstanceStatus'], 'A new gateway reports missing configuration');
    check('', IPS_GetProperty($gateway, 'IPAddress'), 'A new gateway has no preset network destination');
    check(0, $timer->invoke($gatewayInterface, 'SyncData'), 'An unconfigured gateway does not poll');
    check('ERROR', BlueIrisGateway_Login($gateway), 'An unconfigured gateway cannot log in');
    check(104, IPS_GetInstance($gateway)['InstanceStatus'], 'A manual login leaves the missing-configuration status in place');
    IPS_SetProperty($gateway, 'IPAddress', '127.0.0.1');
    IPS_SetProperty($gateway, 'Port', $port);
    IPS_SetProperty($gateway, 'Username', '');
    IPS_ApplyChanges($gateway);
    check(104, IPS_GetInstance($gateway)['InstanceStatus'], 'A host alone does not configure the gateway without a username');
    check(0, $timer->invoke($gatewayInterface, 'SyncData'), 'A gateway without a username does not poll');
    foreach (['IPAddress' => '127.0.0.1', 'Port' => $port, 'Timeout' => 1, 'Username' => 'fixture-user', 'Password' => 'fixture-password', 'Debug' => true] as $name => $setting) {
        IPS_SetProperty($gateway, $name, $setting);
    }
    IPS_ApplyChanges($gateway);
    check(106, IPS_GetInstance($gateway)['InstanceStatus'], 'Applying valid settings does not report an established connection');

    $camera = IPS_CreateInstance($cameraModule);
    IPS_SetProperty($camera, 'ShortName', 'Front.1');
    IPS_ApplyChanges($camera);
    $otherCamera = IPS_CreateInstance($cameraModule);
    IPS_SetProperty($otherCamera, 'ShortName', 'Front.1');
    IPS_ApplyChanges($otherCamera);
    IPS_DisconnectInstance($otherCamera);
    IPS_ConnectInstance($otherCamera, $otherGateway);
    $system = IPS_CreateInstance($systemModule);
    $otherSystem = IPS_CreateInstance($systemModule);
    IPS_DisconnectInstance($otherSystem);
    IPS_ConnectInstance($otherSystem, $otherGateway);
    $configurator = IPS_CreateInstance($configuratorModule);
    $otherConfigurator = IPS_CreateInstance($configuratorModule);
    IPS_DisconnectInstance($otherConfigurator);
    IPS_ConnectInstance($otherConfigurator, $otherGateway);

    $systemInterface = IPS\InstanceManager::getInstanceInterface($system);
    check(10000, $timer->invoke($gatewayInterface, 'SyncData'), 'Gateway timer uses milliseconds');
    check(0, $timer->invoke($systemInterface, 'SyncData'), 'System timer is disabled by default');
    IPS_SetProperty($system, 'GetClips', true);
    IPS_SetProperty($system, 'GetAlerts', true);
    IPS_SetProperty($system, 'GetLog', true);
    IPS_ApplyChanges($system);
    check(60000, $timer->invoke($systemInterface, 'SyncData'), 'Enabled system timer uses milliseconds');

    $recording = IPS_GetObjectIDByIdent('isRecording', $camera);
    $cpu = IPS_GetObjectIDByIdent('CPU', $system);
    $healthPollStart = time();
    BlueIrisGateway_SyncData($gateway);
    check(true, value($camera, 'isRecording'), 'Matching camera is updated and the camera with a longer name is ignored');
    check(102, IPS_GetInstance($gateway)['InstanceStatus'], 'A successful authenticated poll reports an established connection');
    check(false, value($otherCamera, 'isRecording'), 'Camera on the other gateway is untouched');
    check(36, value($system, 'CPU'), 'System status arrives through the gateway');
    check(64.0, value($system, 'Mem'), 'RAM bytes are converted to MiB');
    check(0, value($otherSystem, 'CPU'), 'Other gateway system is untouched');
    $healthTimeID = IPS_GetObjectIDByIdent('LastSuccessfulConnection', $system);
    $healthTime = GetValue($healthTimeID);
    check(true, $healthTime >= $healthPollStart && $healthTime <= time(), 'Successful status records the local connection time');
    check('~UnixTimestamp', IPS_GetVariable($healthTimeID)['VariableProfile'], 'Connection time uses the built-in timestamp profile');
    check(0, value($otherSystem, 'LastSuccessfulConnection'), 'Health is scoped to the connected gateway');
    check('Eingang Süd', value($system, 'CamerasWithoutSignal'), 'Only enabled individual cameras are listed once');
    check(3, value($system, 'Warnings'), 'The Blue Iris warning count accepts the returned integer string');
    $profileID = IPS_GetObjectIDByIdent('Profile', $system);
    check('Day', value($system, 'ProfileName'), 'The displayed Blue Iris profile name comes from login metadata');
    check(0, value($system, 'ProfileMode'), 'The run state is displayed as reported by Blue Iris');
    check(false, SymconBlueIrisSystem_SetProfileMode($system, 2, 2), 'Profile control is opt-in');
    IPS_SetProperty($system, 'EnableProfileControl', true);
    IPS_ApplyChanges($system);
    check($profileID, IPS_GetObjectIDByIdent('Profile', $system), 'Enabling profile control keeps the existing Profile ID');
    $profileForm = json_decode($systemInterface->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
    check('Night', $profileForm['actions'][0]['options'][2]['caption'], 'The selector displays names from this gateway');
    check(true, SymconBlueIrisSystem_SetProfileMode($system, 2, 2), 'Switching temporarily is confirmed by a fresh status response');
    check('Night', value($system, 'ProfileName'), 'The confirmed profile name is displayed');
    check(2, value($system, 'ProfileMode'), 'Temporary mode uses the JSON response code');
    check(true, SymconBlueIrisSystem_SetProfileMode($system, 2, 2), 'Repeating the same action is idempotent');
    check(1, json_decode(file_get_contents($profileStateFile), true)['writes'], 'Repeating the action avoids a second write');
    check(true, SymconBlueIrisSystem_SetProfileMode($system, 1, -1), 'Holding the current profile is confirmed');
    check(1, value($system, 'ProfileMode'), 'Held mode uses the JSON response code');
    check(false, SymconBlueIrisSystem_SetProfileMode($system, 2, 7), 'A write without matching readback is reported as failed');
    check('Night', value($system, 'ProfileName'), 'A rejected write does not display the requested profile');
    check(true, SymconBlueIrisSystem_SetProfileMode($system, 0, -1), 'Returning to the schedule is confirmed');
    check('Day', value($system, 'ProfileName'), 'The schedule may resume on a different profile');
    check(0, value($system, 'ProfileMode'), 'The confirmed schedule state is displayed');
    $fixtureProfileState = json_decode(file_get_contents($profileStateFile), true, 512, JSON_THROW_ON_ERROR);
    $fixtureProfileState['admin'] = false;
    file_put_contents($profileStateFile, json_encode($fixtureProfileState, JSON_THROW_ON_ERROR));
    check(false, SymconBlueIrisSystem_SetProfileMode($system, 2, 2), 'Accounts without admin rights cannot change the profile');
    check($fixtureProfileState['writes'], json_decode(file_get_contents($profileStateFile), true)['writes'], 'An unauthorized profile change is never sent');
    unset($fixtureProfileState['admin']);
    file_put_contents($profileStateFile, json_encode($fixtureProfileState, JSON_THROW_ON_ERROR));
    $storage = "Test A: 1.5 GiB free of 4.0 GiB, 0.5 GiB used by Blue Iris, 3.0 GiB allocated | overallocated by 1.0 GiB\n"
        . 'Test B: 4.0 GiB free of 4.0 GiB, 0.0 GiB used by Blue Iris, 1.0 GiB allocated';
    check($storage, value($system, 'StorageStatus'), 'Storage distinguishes free space from Blue Iris allocation');

    check(false, @IPS_GetObjectIDByIdent('RecentAlerts', $camera), 'Recent alerts are opt-in');
    IPS_SetProperty($camera, 'ShowRecentAlerts', true);
    IPS_ApplyChanges($camera);
    BlueIrisGateway_SyncData($gateway);
    $alertHTML = value($camera, 'RecentAlerts');
    check(3, substr_count($alertHTML, '<article'), 'Only the three newest distinct alarms for the camera are displayed');
    check(true, str_contains($alertHTML, 'person:92% &lt;tag&gt;'), 'The AI memo is displayed and HTML-escaped');
    check(true, str_contains($alertHTML, '/ui3.htm?rec=90001"'), 'The direct link opens the exact alert record');
    check(true, str_contains($alertHTML, '/ui3.htm?rec=70003-500"'), 'A clip link falls back to the supplied offset when the alert ID is missing');
    check(true, str_contains($alertHTML, 'data:image/jpeg;base64,'), 'The preview is shown with the alarm');
    check(false, str_contains($alertHTML, 'other camera') || str_contains($alertHTML, 'old alarm'), 'Other cameras and older alarms are excluded');
    check(false, str_contains($alertHTML, 'fixture-session') || str_contains($alertHTML, 'fixture-password'), 'The overview contains no session or credentials');
    check(false, @IPS_GetObjectIDByIdent('RecentAlerts', $otherCamera), 'A camera on another gateway stays excluded');

    check(false, @IPS_GetObjectIDByIdent('AlertEvent', $camera), 'Alarm events are opt-in per camera');
    $alarmBody = '@7001|2026-09-16T18:10:12.345+02:00|Front.1|MOTION_A|person:92%';
    $alarmToken = str_repeat('fixture-', 5);
    $deliverAlarm = static function (string $method, string $body, string $token) use ($gateway): int
    {
        $encoded = base64_encode($body);
        $signature = hash_hmac('sha256', $method . "\n" . $encoded, $token);
        return BlueIrisGateway_ProcessAlarmWebhook($gateway, $method, $signature, $encoded);
    };
    check(404, $deliverAlarm('POST', $alarmBody, $alarmToken), 'Alarm webhook is disabled by default');
    $legacyHook = IPS_CreateScript(0);
    IPS_SetParent($legacyHook, $gateway);
    IPS_SetIdent($legacyHook, 'AlarmWebhook');
    IPS_SetScriptContent($legacyHook, <<<'PHP'
        <?php
        if (($_IPS['SENDER'] ?? '') === 'WebHook') {
            BlueIrisGateway_ProcessAlarmWebhook(IPS_GetParent($_IPS['SELF']));
        }
        PHP);
    IPS_SetProperty($gateway, 'AlarmWebhookToken', $alarmToken);
    IPS_ApplyChanges($gateway);
    check($legacyHook, IPS_GetObjectIDByIdent('AlarmWebhook', $gateway), 'Existing webhook registrations keep their script ID');
    check(true, str_contains(IPS_GetScriptContent($legacyHook), "file_get_contents('php://input'"), 'The existing script is migrated to read the request in its own context');
    $postAlarm = static fn (string $body): int => $deliverAlarm('POST', $body, $alarmToken);
    check(404, $postAlarm($alarmBody), 'An authenticated alarm only reaches opted-in cameras');
    IPS_SetProperty($camera, 'EnableAlarmEvents', true);
    IPS_ApplyChanges($camera);
    IPS_SetProperty($otherCamera, 'EnableAlarmEvents', true);
    IPS_ApplyChanges($otherCamera);
    $alarmEventID = IPS_GetObjectIDByIdent('AlertEvent', $camera);
    check(0, IPS_GetVariable($alarmEventID)['VariableAction'], 'The alarm event is a read-only event source');
    check(403, $deliverAlarm('POST', $alarmBody, 'wrong-token'), 'An invalid signature cannot publish an alarm');
    check(405, $deliverAlarm('GET', $alarmBody, $alarmToken), 'Only POST can publish an event');
    $signature = hash_hmac('sha256', "POST\n" . base64_encode($alarmBody), $alarmToken);
    check(403, BlueIrisGateway_ProcessAlarmWebhook($gateway, 'POST', $signature, base64_encode($alarmBody . ' altered')), 'A signature cannot authorize a different payload');
    check(413, $postAlarm(str_repeat('x', 4097)), 'Oversized payloads are rejected');
    check(422, $postAlarm('@7001|2026-02-30T18:10:12Z|Front.1|MOTION_A|person:92%'), 'An invalid timestamp cannot trigger an automation');
    check(404, $postAlarm(str_replace('Front.1', 'Front.10', $alarmBody)), 'A different camera name is not treated as a prefix match');
    check('', GetValue($alarmEventID), 'Bad requests leave the event source untouched');
    check(204, $postAlarm($alarmBody), 'An authenticated alarm reaches its configured camera');
    $expectedTime = (new DateTimeImmutable('2026-09-16T16:10:12Z'))->getTimestamp();
    check([
        'id'     => '@7001', 'timestamp' => $expectedTime, 'time' => '2026-09-16T16:10:12.345000Z',
        'camera' => 'Front.1', 'trigger' => 'MOTION_A', 'aiResult' => 'person:92%'
    ], json_decode(GetValue($alarmEventID), true), 'Automation value includes all fields from the same alarm');
    check($expectedTime, value($camera, 'AlertEventTime'), 'Symcon stores the Unix timestamp');
    check('Front.1', value($camera, 'AlertEventCamera'), 'The event records the Blue Iris short name');
    check('MOTION_A', value($camera, 'AlertEventTrigger'), 'The event stores the reported trigger source');
    check('person:92%', value($camera, 'AlertEventAIResult'), 'The event stores the AI memo');
    check('', value($otherCamera, 'AlertEvent'), 'A camera with the same short name on another gateway stays untouched');
    check(204, $postAlarm('@7002|2026-09-16T16:10:12.345Z|Front.1|EXTERNAL|'), 'A distinct alarm in the same millisecond is accepted without an AI result');
    check('', value($camera, 'AlertEventAIResult'), 'An absent AI result clears the previous memo');
    $secondEvent = GetValue($alarmEventID);
    IPS_ApplyChanges($camera);
    check(204, $postAlarm($alarmBody), 'A retried alarm is acknowledged after applying settings again');
    check($secondEvent, GetValue($alarmEventID), 'An out-of-order duplicate cannot replace a newer event');
    IPS_SetProperty($camera, 'EnableAlarmEvents', false);
    IPS_ApplyChanges($camera);
    check(404, $postAlarm(str_replace('@7001', '@7003', $alarmBody)), 'Disabling alarm events prevents further updates');
    check($secondEvent, GetValue($alarmEventID), 'Disabling alarm events preserves the last event and its variable ID');

    check(false, @IPS_GetObjectIDByIdent('Pause15Minutes', $camera), 'Additional camera controls are opt-in');
    IPS_SetProperty($camera, 'EnableCameraControl', true);
    IPS_ApplyChanges($camera);
    $pauseAction = IPS_GetObjectIDByIdent('Pause15Minutes', $camera);
    $manualAction = IPS_GetObjectIDByIdent('isManRec', $camera);
    check($camera, IPS_GetVariable($pauseAction)['VariableAction'], 'The timed pause is exposed as a Symcon action');
    check($camera, IPS_GetVariable($manualAction)['VariableAction'], 'The manual recording switch has its own Symcon action');
    check('Pause for 15 minutes', IPS_GetVariableProfile('BlueIris.Pause15Minutes')['Associations'][0]['Name'], 'The pulse action has a single descriptive choice');
    BlueIrisGateway_SyncData($gateway);
    check(false, GetValue($manualAction), 'An automatic recording does not activate the manual recording switch');
    RequestAction($pauseAction, 1);
    check(true, value($camera, 'isPaused'), 'The timed pause is confirmed from the camera list');
    $pauseRejected = false;
    try {
        RequestAction($pauseAction, 1);
    } catch (RuntimeException $error) {
        $pauseRejected = str_contains($error->getMessage(), 'already paused');
    }
    check(true, $pauseRejected, 'Repeated pause leaves the running timer alone');
    RequestAction(IPS_GetObjectIDByIdent('isEnabled', $camera), false);
    RequestAction($manualAction, true);
    check(true, GetValue($manualAction), 'The camera confirms the start of manual recording');
    RequestAction($manualAction, true);
    RequestAction($manualAction, false);
    check(false, GetValue($manualAction), 'The camera confirms the stop of manual recording');
    check(true, GetValue($recording), 'The general recording status remains independent');
    $cameraFixtureState = json_decode(file_get_contents($profileStateFile), true, 512, JSON_THROW_ON_ERROR);
    check(900, $cameraFixtureState['camera']['pause'], 'A repeated pause and the enable action do not extend the Blue Iris timer');
    check([
        ['camera' => 'Front.1', 'pause' => 10],
        ['camera' => 'Front.1', 'manrec' => true],
        ['camera' => 'Front.1', 'manrec' => false]
    ], $cameraFixtureState['camera']['writes'], 'Only the three distinct writes reach the correct camera with the expected values');
    $groupAction = $gatewayInterface->ForwardData(BlueIris\DataMessage::encode(BlueIris\DataMessage::CAMERA_REQUEST, [
        'cmd' => 'SetCameraControl', 'data' => ['camera' => 'Overview', 'pause' => true]
    ]));
    check(false, json_decode($groupAction, true)['confirmed'], 'Named camera groups cannot be paused by the new action');
    check($cameraFixtureState, json_decode(file_get_contents($profileStateFile), true), 'Group action does not reach the write endpoint');
    $cameraFixtureState['admin'] = false;
    file_put_contents($profileStateFile, json_encode($cameraFixtureState, JSON_THROW_ON_ERROR));
    $permissionRejected = false;
    try {
        RequestAction($manualAction, true);
    } catch (RuntimeException $error) {
        $permissionRejected = str_contains($error->getMessage(), 'could not confirm');
    }
    check(true, $permissionRejected, 'Without camera administration rights the action is rejected');
    check($cameraFixtureState, json_decode(file_get_contents($profileStateFile), true), 'Unauthorized actions are not sent to the write endpoint');
    unset($cameraFixtureState['admin']);
    $cameraFixtureState['ignoreManRec'] = true;
    file_put_contents($profileStateFile, json_encode($cameraFixtureState, JSON_THROW_ON_ERROR));
    $recordingRejected = false;
    try {
        RequestAction($manualAction, true);
    } catch (RuntimeException $error) {
        $recordingRejected = str_contains($error->getMessage(), 'could not confirm');
    }
    check(true, $recordingRejected, 'A write acknowledgement without a state change is reported as failed');
    check(false, GetValue($manualAction), 'Failed actions leave the reported recording state in place');
    $cameraFixtureState = json_decode(file_get_contents($profileStateFile), true, 512, JSON_THROW_ON_ERROR);
    unset($cameraFixtureState['ignoreManRec']);
    file_put_contents($profileStateFile, json_encode($cameraFixtureState, JSON_THROW_ON_ERROR));
    RequestAction(IPS_GetObjectIDByIdent('isPaused', $camera), false);
    BlueIrisGateway_SyncData($gateway);
    check(false, value($camera, 'isPaused'), 'The existing pause switch can end the timed pause early');
    IPS_SetProperty($camera, 'EnableCameraControl', false);
    IPS_ApplyChanges($camera);
    check(0, IPS_GetVariable($manualAction)['VariableAction'], 'Disabling camera controls removes the action');
    check(false, IPS_GetObject($manualAction)['ObjectIsHidden'], 'Disabling the action preserves the visible variable');
    IPS_SetProperty($camera, 'EnableCameraControl', true);
    IPS_ApplyChanges($camera);
    check($manualAction, IPS_GetObjectIDByIdent('isManRec', $camera), 'Re-enabling camera controls keeps the ID');

    $rows = formValues($configurator);
    check($system, $rows[0]['instanceID'], 'Configurator uses this gateway system');
    $cameras = array_column(array_slice($rows, 2), null, 'shortName');
    check($camera, $cameras['Front.1']['instanceID'], 'Configurator uses this gateway camera');
    check('Eingang Süd', $cameras['Front.1']['name'], 'UTF-8 survives the HTTP and Symcon data flow');
    check(0, $cameras['Front.10']['instanceID'], 'Unconfigured camera appears as a create option');
    $otherRows = formValues($otherConfigurator);
    check($otherSystem, $otherRows[0]['instanceID'], 'Second configurator uses its own system');
    check($otherCamera, $otherRows[2]['instanceID'], 'Second configurator lists its camera even before discovery');

    $cameraInterface = IPS\InstanceManager::getInstanceInterface($camera);
    $cameraInterface->ReceiveData('malformed-json');
    $cameraInterface->ReceiveData(json_encode(['DataID' => '{00000000-0000-0000-0000-000000000000}', 'Buffer' => '{}']));
    $systemInterface->ReceiveData('{"Buffer":"{}"}');
    check(null, $gatewayInterface->ForwardData('{"Buffer":[] }'), 'Malformed command does not reach Blue Iris');
    check(true, value($camera, 'isRecording'), 'Malformed messages preserve camera status');

    $systemInterface->ReceiveData(BlueIris\DataMessage::encode(BlueIris\DataMessage::SYSTEM_UPDATE, [
        'cmd' => 'CameraSignal', 'payload' => []
    ]));
    check('None', value($system, 'CamerasWithoutSignal'), 'A complete signal report with no outages clears the list');
    BlueIrisGateway_SyncData($gateway);

    check(['camera' => 'Front.1', 'enable' => false], json_decode($cameraInterface->CamConfig(null, false), true), 'Camera config keeps optional false values');
    check('success', SymconBlueIrisCam_PTZ($camera, 1, 1), 'PTZ passes the up/down option');
    IPS_SetProperty($camera, 'PTZ', true);
    IPS_ApplyChanges($camera);
    $cameraInterface->RequestAction('PTZPreset', '102');
    check(102, value($camera, 'PTZPreset'), 'The legacy PTZ action accepts a numeric string');
    check('success', SymconBlueIrisCam_Trigger($camera), 'Recording trigger response is preserved');
    check(3, json_decode($systemInterface->Status(null, 3), true)['profile'], 'System status command forwards the requested profile');
    check(false, json_decode($systemInterface->SysConfig(false), true)['archive'], 'System config forwards optional false values');
    SymconBlueIrisSystem_SyncData($system);
    foreach (['Clips' => 'cliplist', 'Alerts' => 'alertlist', 'Log' => 'log'] as $ident => $response) {
        check([$response], json_decode(value($system, $ident), true), 'Optional system data arrives for ' . $ident);
    }

    SymconBlueIrisCam_CreateMediaFile($camera);
    $media = mediaID($camera);
    check(true, IPS_MediaExists($media), 'Stream media is created');
    SymconBlueIrisCam_CreateMediaFile($camera);
    check($media, mediaID($camera), 'Creating the stream again preserves the media ID');

    check(false, @IPS_GetObjectIDByIdent('Snapshot', $camera), 'A camera has no image medium before the first request');
    check(true, SymconBlueIrisCam_RefreshSnapshot($camera), 'The camera can fetch a live JPEG and save a Symcon image medium');
    $snapshot = IPS_GetObjectIDByIdent('Snapshot', $camera);
    check(MEDIATYPE_IMAGE, BlueIris\IPS_GetMedia($snapshot)['MediaType'], 'Snapshot is an image medium');
    check(false, $snapshot === $media, 'Snapshot and stream use different media IDs');
    $snapshotAction = IPS_GetObjectIDByIdent('RefreshSnapshot', $camera);
    check($camera, IPS_GetVariable($snapshotAction)['VariableAction'], 'The snapshot can be requested as a Symcon action');
    $firstImage = base64_decode(BlueIris\IPS_GetMedia($snapshot)['Content'], true);
    check(IMAGETYPE_JPEG, getimagesizefromstring($firstImage)[2], 'Saved content is a JPEG');
    check(true, str_contains($firstImage, '/image/Front.1?cache=1 frame 1'), 'The exact camera supplies the saved image');
    $snapshotState = json_decode(file_get_contents($profileStateFile), true, 512, JSON_THROW_ON_ERROR);
    $snapshotState['snapshotFrame'] = 2;
    file_put_contents($profileStateFile, json_encode($snapshotState, JSON_THROW_ON_ERROR));
    RequestAction($snapshotAction, 1);
    check($snapshot, IPS_GetObjectIDByIdent('Snapshot', $camera), 'Refreshing keeps the image media ID');
    $updatedImage = BlueIris\IPS_GetMedia($snapshot)['Content'];
    check(true, str_contains(base64_decode($updatedImage, true), '/image/Front.1?cache=1 frame 2'), 'The action saves a fresh frame');
    foreach (['html', 'truncated'] as $response) {
        $snapshotState['snapshotResponse'] = $response;
        file_put_contents($profileStateFile, json_encode($snapshotState, JSON_THROW_ON_ERROR));
        check(false, SymconBlueIrisCam_RefreshSnapshot($camera), 'A ' . $response . ' response is rejected');
        check($updatedImage, BlueIris\IPS_GetMedia($snapshot)['Content'], 'A failed download preserves the last valid image');
    }
    unset($snapshotState['snapshotResponse']);
    file_put_contents($profileStateFile, json_encode($snapshotState, JSON_THROW_ON_ERROR));
    $secondSnapshotCamera = IPS_CreateInstance($cameraModule);
    IPS_SetProperty($secondSnapshotCamera, 'ShortName', 'Room & Door');
    IPS_ApplyChanges($secondSnapshotCamera);
    $GLOBALS['rejectSnapshotContentWrite'] = true;
    $mediaIDsBeforeWrite = array_filter(IPS_GetObjectList(), 'IPS_MediaExists');
    check(false, SymconBlueIrisCam_RefreshSnapshot($secondSnapshotCamera), 'A failed first media write is reported');
    check($mediaIDsBeforeWrite, array_filter(IPS_GetObjectList(), 'IPS_MediaExists'), 'Failure to save rolls back the new media object');
    unset($GLOBALS['rejectSnapshotContentWrite']);
    check(true, SymconBlueIrisCam_RefreshSnapshot($secondSnapshotCamera), 'Another camera with a special character can fetch its own image');
    $secondSnapshot = IPS_GetObjectIDByIdent('Snapshot', $secondSnapshotCamera);
    check(false, $snapshot === $secondSnapshot, 'Each camera gets a distinct image media ID');
    check(true, str_contains(base64_decode(BlueIris\IPS_GetMedia($secondSnapshot)['Content'], true), '/image/Room%20%26%20Door?cache=1'), 'Camera names are encoded as a URL path segment');
    check($media, mediaID($camera), 'The existing stream keeps its media ID');
    $nonCamera = IPS_CreateInstance($cameraModule);
    IPS_SetProperty($nonCamera, 'ShortName', 'Overview');
    IPS_ApplyChanges($nonCamera);
    check(false, SymconBlueIrisCam_RefreshSnapshot($nonCamera), 'A named group cannot create an individual snapshot');
    check(false, @IPS_GetObjectIDByIdent('Snapshot', $nonCamera), 'A group request leaves no image medium');

    $cameraLinkRequest = json_encode([
        'DataID' => '{95E9AD15-F5B0-01C6-4FF2-9093B9BD4E36}',
        'Buffer' => '{"cmd":"GetLink"}'
    ], JSON_THROW_ON_ERROR);
    check('http://127.0.0.1:' . $port, json_decode($gatewayInterface->ForwardData($cameraLinkRequest), true)['link'], 'Existing gateways default to HTTP');

    $otherGatewayInterface = IPS\InstanceManager::getInstanceInterface($otherGateway);
    foreach (['IPAddress' => '127.0.0.1', 'Port' => $port, 'Timeout' => 1, 'Protocol' => 'https'] as $name => $setting) {
        IPS_SetProperty($otherGateway, $name, $setting);
    }
    IPS_ApplyChanges($otherGateway);
    check('https://127.0.0.1:' . $port, json_decode($otherGatewayInterface->ForwardData($cameraLinkRequest), true)['link'], 'MJPEG uses the configured HTTPS scheme and port');
    check('ERROR', BlueIrisGateway_Login($otherGateway), 'HTTPS rejects the HTTP fixture without falling back');
    check(false, IPS_GetInstance($otherGateway)['InstanceStatus'] === 102, 'The HTTPS connection failure is visible');

    IPS_SetProperty($otherGateway, 'TlsCertificate', "-----BEGIN CERTIFICATE-----\ninvalid\n-----END CERTIFICATE-----");
    IPS_ApplyChanges($otherGateway);
    check(206, IPS_GetInstance($otherGateway)['InstanceStatus'], 'Malformed PEM is rejected during HTTPS configuration');
    check(0, $timer->invoke($otherGatewayInterface, 'SyncData'), 'Malformed PEM disables automatic requests');
    check('ERROR', BlueIrisGateway_Login($otherGateway), 'The API does not fall back when a PEM is invalid');
    $link = json_decode($otherGatewayInterface->ForwardData($cameraLinkRequest), true);
    check(null, $link['link'], 'Malformed PEM blocks stream setup instead of using default trust');
    check(false, array_key_exists('tlsCertificate', $link), 'Malformed PEM is not forwarded to the camera');

    IPS_SetProperty($otherGateway, 'Protocol', 'http');
    IPS_ApplyChanges($otherGateway);
    check('http://127.0.0.1:' . $port, json_decode($otherGatewayInterface->ForwardData($cameraLinkRequest), true)['link'], 'The PEM field does not affect HTTP');

    IPS_SetProperty($otherGateway, 'Protocol', 'unsupported');
    IPS_ApplyChanges($otherGateway);
    check(201, IPS_GetInstance($otherGateway)['InstanceStatus'], 'Invalid protocols are rejected');
    check(null, json_decode($otherGatewayInterface->ForwardData($cameraLinkRequest), true)['link'], 'Invalid protocols yield no stream URL');

    $setBuffer = new ReflectionMethod(IPSModule::class, 'SetBuffer');
    $setBuffer->invoke($gatewayInterface, 'BlueIrisSession', 'expired-fixture-session');
    check('fixture-session', BlueIrisGateway_Login($gateway), 'Expired session is replaced');
    check(true, BlueIrisGateway_Logout($gateway, 'fixture-session'), 'Logout keeps the public boolean result');

    IPS_SetProperty($gateway, 'Password', 'fixture-incorrect');
    IPS_ApplyChanges($gateway);
    check(106, IPS_GetInstance($gateway)['InstanceStatus'], 'A changed connection configuration awaits verification again');
    check('ERROR', BlueIrisGateway_Login($gateway), 'Wrong credentials return the legacy error value');
    check(205, IPS_GetInstance($gateway)['InstanceStatus'], 'Wrong credentials set the instance status');
    SetValue($healthTimeID, 100);
    BlueIrisGateway_SyncData($gateway);
    check(100, GetValue($healthTimeID), 'A failed connection cannot advance the last success');
    check('Eingang Süd', value($system, 'CamerasWithoutSignal'), 'A failed poll retains the last camera signal state');
    check(3, value($system, 'Warnings'), 'A failed poll retains the last warning count');
    check($storage, value($system, 'StorageStatus'), 'A failed poll retains the last storage state');
    IPS_SetProperty($gateway, 'Password', 'fixture-password');
    IPS_ApplyChanges($gateway);

    check('{}', BlueIrisGateway_SendJSONData($gateway, 'http-error', '{}'), 'HTTP error is contained');
    check(203, IPS_GetInstance($gateway)['InstanceStatus'], 'HTTP errors set the instance status');
    check('{}', BlueIrisGateway_SendJSONData($gateway, 'invalid-json', '{}'), 'Unexpected response body is contained');
    check(203, IPS_GetInstance($gateway)['InstanceStatus'], 'Malformed JSON sets the instance status');

    IPS_ApplyChanges($camera);
    IPS_ApplyChanges($system);
    check($recording, IPS_GetObjectIDByIdent('isRecording', $camera), 'Reapplying does not replace camera variables');
    check($cpu, IPS_GetObjectIDByIdent('CPU', $system), 'Reapplying does not replace system variables');
    check($healthTimeID, IPS_GetObjectIDByIdent('LastSuccessfulConnection', $system), 'Reapplying preserves health variable IDs');
    check($media, mediaID($camera), 'Reapplying preserves the stream media object');

    check('{}', BlueIrisGateway_SendJSONData($gateway, 'timeout', '{}'), 'A connected server that stalls times out');
    check(204, IPS_GetInstance($gateway)['InstanceStatus'], 'Timeout sets the instance status');
    $debug = json_encode(IPS\DebugServer::getDebugMessages($gateway), JSON_THROW_ON_ERROR);
    check(true, str_contains($debug, 'Blue Iris'), 'Gateway records safe diagnostic context');
    foreach (['fixture-password', 'fixture-incorrect', 'fixture-session', 'fixture-user'] as $secret) {
        check(false, str_contains($debug, $secret), 'Gateway diagnostics omit credentials and sessions');
    }

    $certificate = <<<'PEM'
-----BEGIN CERTIFICATE-----
MIIBlTCCATugAwIBAgIUV7N6rT1vcxEdHac5VsRBE4OuWkkwCgYIKoZIzj0EAwIw
IDEeMBwGA1UEAwwVYmx1ZWlyaXMtdGVzdC5pbnZhbGlkMB4XDTI2MTEyNjE1MjM1
OVoXDTI3MTEyNjE1MjM1OVowIDEeMBwGA1UEAwwVYmx1ZWlyaXMtdGVzdC5pbnZh
bGlkMFkwEwYHKoZIzj0CAQYIKoZIzj0DAQcDQgAEPw1ii6eoPU6yP/SeLlTzF58D
SDY6z4hp7hsbwO+Q5A8WyQxwwwnV3gKbFb02KtEsXWEa2AsRoafjlmFslvVbL6NT
MFEwHQYDVR0OBBYEFOSJ1OvhZEeuffgEAHGsanGxjlCYMB8GA1UdIwQYMBaAFOSJ
1OvhZEeuffgEAHGsanGxjlCYMA8GA1UdEwEB/wQFMAMBAf8wCgYIKoZIzj0EAwID
SAAwRQIgZVMHAJw1jrzp3Ky3Ax8PPPtKKTH20PcrX3xaB9yyp9gCIQCmLWykdbsv
qjcZLMmuZA6w2nheXL0WAypCegtcvuNB6w==
-----END CERTIFICATE-----
PEM;
    $form = json_decode($gatewayInterface->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
    $labels = array_column($form['elements'], 'caption', 'name');
    check('HTTPS uses the Symcon trust store', $labels['TlsCertificateStatus'], 'Without a custom certificate the form shows default trust');
    $panels = array_values(array_filter($form['elements'], static fn (array $field): bool => $field['type'] === 'ExpansionPanel'));
    check(false, $panels[0]['expanded'], 'Manual PEM input starts collapsed');
    check('TlsCertificate', $panels[0]['items'][0]['name'], 'Manual editing keeps the existing property');
    check('SelectFile', $form['actions'][1]['popup']['items'][1]['type'], 'The import dialog offers a file selector');

    $upload = base64_encode("\xEF\xBB\xBF" . $certificate . "\r\n");
    IPS_SetProperty($gateway, 'Interval', 11);
    $beforeImport = IPS_GetConfiguration($gateway);
    check('', BlueIrisGateway_ImportTlsCertificate($gateway, $upload), 'Import accepts a public PEM with a UTF-8 BOM alongside pending edits');
    check(['TlsCertificate' => ['value' => $certificate]], $gatewayInterface->formUpdates, 'Import only queues the validated certificate for the native form');
    check($beforeImport, IPS_GetConfiguration($gateway), 'Import leaves the stored configuration untouched');
    check(true, IPS_HasChanges($gateway), 'Import leaves other pending edits unapplied');
    $form = json_decode($gatewayInterface->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
    check('HTTPS uses the Symcon trust store', array_column($form['elements'], 'caption', 'name')['TlsCertificateStatus'], 'The connection still uses the saved trust settings before Apply');
    IPS_ResetChanges($gateway);
    $gatewayInterface->formUpdates = [];
    check($beforeImport, IPS_GetConfiguration($gateway), 'Discarding the form leaves its original configuration intact');

    IPS_SetProperty($gateway, 'Interval', 11);
    check('', BlueIrisGateway_ImportTlsCertificate($gateway, $upload), 'The certificate can be imported again after discarding');
    IPS_SetProperty($gateway, 'TlsCertificate', $gatewayInterface->formUpdates['TlsCertificate']['value']);
    IPS_ApplyChanges($gateway);
    $saved = IPS_GetConfiguration($gateway);
    check($certificate, json_decode($saved, true)['TlsCertificate'], 'The form certificate is saved by the normal Apply operation');
    check(11, IPS_GetProperty($gateway, 'Interval'), 'Applying the form also saves its unrelated pending setting');
    $form = json_decode($gatewayInterface->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
    $labels = array_column($form['elements'], 'caption', 'name');
    check('PEM certificate stored for HTTPS', $labels['TlsCertificateStatus'], 'The saved certificate has a compact status');

    $gatewayInterface->formUpdates = [];
    $invalid = 'The file must contain only public PEM certificates supported by this PHP runtime.';
    check($invalid, BlueIrisGateway_ImportTlsCertificate($gateway, '!!'), 'Invalid base64 is rejected');
    check($invalid, BlueIrisGateway_ImportTlsCertificate($gateway, base64_encode($certificate . "\n-----BEGIN PRIVATE KEY-----\nTEST\n-----END PRIVATE KEY-----")), 'Files with a private key section are rejected');
    check('The certificate file exceeds 64 KiB.', BlueIrisGateway_ImportTlsCertificate($gateway, base64_encode(str_repeat('X', 64 * 1024 + 1))), 'Oversized files are rejected');
    check([], $gatewayInterface->formUpdates, 'Rejected imports do not overwrite a form draft');
    $gatewayInterface->formAvailable = false;
    check('The PEM certificate could not be loaded into the form.', BlueIrisGateway_ImportTlsCertificate($gateway, $upload), 'A failed form update returns an error');
    $gatewayInterface->formAvailable = true;
    check($saved, IPS_GetConfiguration($gateway), 'Rejected uploads preserve the saved certificate and surrounding settings');

    $quietCamera = IPS_CreateInstance($cameraModule);
    IPS_SetProperty($quietCamera, 'ShortName', 'Front.10');
    IPS_SetProperty($quietCamera, 'ShowRecentAlerts', true);
    IPS_ApplyChanges($quietCamera);
    $setBuffer->invoke($gatewayInterface, 'RecentAlertsPoll', '0');
    BlueIrisGateway_SyncData($gateway);
    check(true, str_contains(value($quietCamera, 'RecentAlerts'), 'other camera'), 'A full combined result cannot hide alarms from a quieter camera');
    check(3, substr_count(value($camera, 'RecentAlerts'), '<article'), 'Repeated alerts in the combined list keep the per-camera limit');

    checkStreamMedia($gatewayModule, $cameraModule);

    $visibilityCamera = IPS_CreateInstance($cameraModule);
    foreach (['ShortName' => 'VisibilityFixture', 'EnableAlarmEvents' => true, 'OpenHomeAlarmEnabled' => true, 'EnableCameraControl' => true] as $name => $setting) {
        IPS_SetProperty($visibilityCamera, $name, $setting);
    }
    IPS_ApplyChanges($visibilityCamera);
    $cameraObjects = [];
    foreach (['AlertEventTime', 'AlertEventCamera', 'AlertEventTrigger', 'AlertEventAIResult', 'AlertEvent', 'OpenHomeAlarmStatus', 'RefreshSnapshot', 'Pause15Minutes', 'isManRec'] as $index => $ident) {
        $objectID = IPS_GetObjectIDByIdent($ident, $visibilityCamera);
        $hidden = $index % 2 === 0;
        IPS_SetHidden($objectID, $hidden);
        $cameraObjects[$ident] = [$objectID, $hidden];
    }
    foreach (['VisibilityFixture', 'index', 'VisibilityFixture'] as $shortName) {
        IPS_SetProperty($visibilityCamera, 'ShortName', $shortName);
        IPS_ApplyChanges($visibilityCamera);
        foreach ($cameraObjects as $ident => [$objectID, $hidden]) {
            check($objectID, IPS_GetObjectIDByIdent($ident, $visibilityCamera), "$ident keeps its object ID across camera configuration changes");
            check($hidden, IPS_GetObject($objectID)['ObjectIsHidden'], "$ident preserves the user's visibility setting");
        }
        check($shortName === 'index' ? 0 : $visibilityCamera, IPS_GetVariable($cameraObjects['RefreshSnapshot'][0])['VariableAction'], 'Snapshot action follows camera availability');
    }

    $cameraForm = json_decode(file_get_contents($root . '/SymconBlueIrisCam/form.json'), true, 512, JSON_THROW_ON_ERROR);
    $cameraLocale = json_decode(file_get_contents($root . '/SymconBlueIrisCam/locale.json'), true, 512, JSON_THROW_ON_ERROR);
    $cameraActions = array_column($cameraForm['actions'], 'onClick', 'label');
    foreach ([
        'Update Stream URL' => ['Could not update the stream URL.', 'Die Stream-Adresse konnte nicht aktualisiert werden.'],
        'Fetch snapshot'    => ['Could not fetch or save the snapshot.', 'Das Standbild konnte nicht abgerufen oder gespeichert werden.']
    ] as $label => [$message, $translation]) {
        check(true, str_contains($cameraActions[$label], "IPS_Translate(\$id, '$message')"), "$label translates its error in the camera instance");
        check($translation, $cameraLocale['translations']['de'][$message], "$label has a German translation for its English message");
    }

    $openHomeAlarmRepo = getenv('BLUEIRIS_OPENHOMEALARM_REPO');
    if (is_string($openHomeAlarmRepo) && $openHomeAlarmRepo !== '') {
        IPS\ModuleLoader::loadSingleModule($openHomeAlarmRepo . '/OpenHomeAlarm', '{C5D5848C-2A04-1250-63C6-2FE105C1CA84}');
        require __DIR__ . '/openhomealarm.php';
        checkOpenHomeAlarmIntegration($gatewayModule, $cameraModule);
        echo "OpenHomeAlarm integration checks passed.\n";
    }

    echo "BlueIris integration checks passed.\n";
} finally {
    proc_terminate($fixture);
    proc_close($fixture);
    putenv('BLUEIRIS_PROFILE_FIXTURE_STATE');
    unlink($profileStateFile);
}
