<?php

declare(strict_types=1);

class TestOpenHomeAlarm extends OpenHomeAlarm
{
    protected function getTime(): int
    {
        return 0;
    }

    // The kernel stub does not implement native webhooks. This test uses the local API.
    protected function RegisterHook(string $HookPath): bool
    {
        return true;
    }
}

function checkOpenHomeAlarmIntegration(string $gatewayModule, string $cameraModule): void
{
    $moduleID = '{763D545E-C8B3-A3E2-130A-006A10D6181F}';
    $registry = new ReflectionProperty(IPS\ModuleLoader::class, 'modules');
    $modules = $registry->getValue();
    $modules[$moduleID]['Class'] = TestOpenHomeAlarm::class;
    $registry->setValue(null, $modules);

    $source = 'blueiris.integration.front';
    $receiver = IPS_CreateInstance($moduleID);
    IPS_SetProperty($receiver, 'Partitions', '[{"Enabled":true,"ID":"main","Name":"House"},{"Enabled":true,"ID":"outside","Name":"Outside"}]');
    IPS_SetProperty($receiver, 'ExternalAlarmEventApiEnabled', true);
    IPS_SetProperty($receiver, 'ExternalAlarmEventSources', json_encode([[
        'Enabled'     => true, 'SourceID' => $source, 'Name' => 'Integration camera',
        'PartitionID' => 'outside', 'ArmHome' => false, 'ArmAway' => true, 'ArmNight' => false
    ]], JSON_THROW_ON_ERROR));
    IPS_ApplyChanges($receiver);
    $alarm = IPS\InstanceManager::getInstanceInterface($receiver);
    $currentState = static fn (): array => array_map(
        static fn (array $partition): string => $partition['State']['Name'],
        json_decode($alarm->GetControlState(), true, 512, JSON_THROW_ON_ERROR)['Partitions']
    );

    $token = str_repeat('fixture-', 5);
    $gateway = IPS_CreateInstance($gatewayModule);
    IPS_SetProperty($gateway, 'Interval', 0);
    IPS_SetProperty($gateway, 'AlarmWebhookToken', $token);
    IPS_ApplyChanges($gateway);
    $camera = IPS_CreateInstance($cameraModule);
    IPS_DisconnectInstance($camera);
    IPS_ConnectInstance($camera, $gateway);
    IPS_SetProperty($camera, 'ShortName', 'Integration.Camera');
    IPS_SetProperty($camera, 'EnableAlarmEvents', true);
    IPS_SetProperty($camera, 'OpenHomeAlarmInstance', $receiver);
    IPS_SetProperty($camera, 'OpenHomeAlarmSourceID', $source);
    IPS_ApplyChanges($camera);

    $post = static function (string $id, int $timestamp) use ($gateway, $token): int
    {
        $body = $id . '|' . gmdate('Y-m-d\TH:i:s\Z', $timestamp) . '|Integration.Camera|MOTION_A|person:92%';
        $encoded = base64_encode($body);
        return BlueIrisGateway_ProcessAlarmWebhook($gateway, 'POST', hash_hmac('sha256', "POST\n" . $encoded, $token), $encoded);
    };
    $now = time();
    check(true, $alarm->ArmPartition('outside', 'away', 0), 'The isolated OpenHomeAlarm area can be armed');
    check(204, $post('@81001', $now), 'The local Blue Iris alarm is processed with forwarding disabled');
    check(['main' => 'disarmed', 'outside' => 'armed'], $currentState(), 'Configuring a target alone does not forward alarms');
    check(false, @IPS_GetObjectIDByIdent('OpenHomeAlarmStatus', $camera), 'No delivery status variable is created by default');

    IPS_SetProperty($camera, 'OpenHomeAlarmEnabled', true);
    IPS_ApplyChanges($camera);
    check('The selected OpenHomeAlarm source is ready.', SymconBlueIrisCam_CheckOpenHomeAlarmConnection($camera), 'The read-only check verifies the configured source');
    check(['main' => 'disarmed', 'outside' => 'armed'], $currentState(), 'Checking the connection emits no alarm even when the area is armed');

    IPS_SetProperty($camera, 'OpenHomeAlarmSourceID', 'blueiris.integration.unknown');
    IPS_ApplyChanges($camera);
    check(204, $post('@81002', $now), 'An unmapped camera retains its local alarm event');
    check('The source ID is not configured in OpenHomeAlarm.', value($camera, 'OpenHomeAlarmStatus'), 'An unapproved source reports a configuration problem');
    check(['main' => 'disarmed', 'outside' => 'armed'], $currentState(), 'An unapproved source cannot alarm an area');
    IPS_SetProperty($camera, 'OpenHomeAlarmSourceID', $source);
    IPS_ApplyChanges($camera);

    check(204, $post('@81003', $now - 305), 'A stale alarm still goes through the existing local camera flow');
    check('OpenHomeAlarm could not process the alarm.', value($camera, 'OpenHomeAlarmStatus'), 'An expired delivery is reported');
    check(['main' => 'disarmed', 'outside' => 'armed'], $currentState(), 'OpenHomeAlarm checks the original occurrence time');

    check(true, $alarm->DisarmPartition('outside'), 'The isolated area can be disarmed');
    check(204, $post('@81004', $now), 'An alarm is acknowledged locally when the area is disarmed');
    check('The OpenHomeAlarm area was not armed.', value($camera, 'OpenHomeAlarmStatus'), 'The bridge displays the receiving area state');
    check(true, $alarm->ArmPartition('outside', 'home', 0), 'The isolated area can use the home mode');
    check(204, $post('@81005', $now), 'A camera alarm still updates locally in a disallowed mode');
    check('The source is not enabled for the active arming mode.', value($camera, 'OpenHomeAlarmStatus'), 'OpenHomeAlarm enforces the permitted modes');
    check(true, $alarm->DisarmPartition('outside'), 'The isolated area can leave home mode');
    check(true, $alarm->ArmPartition('outside', 'away', 0), 'The isolated area can return to the allowed mode');
    check(204, $post('@81004', $now), 'A replay of a disarmed event is acknowledged');
    check(['main' => 'disarmed', 'outside' => 'armed'], $currentState(), 'A disarmed event cannot alarm the area later');

    check(204, $post('@81006', $now), 'A confirmed camera alarm reaches the real OpenHomeAlarm API');
    check('OpenHomeAlarm accepted the alarm.', value($camera, 'OpenHomeAlarmStatus'), 'An accepted delivery is shown at the camera');
    check(['main' => 'disarmed', 'outside' => 'alarm'], $currentState(), 'Only the mapped armed area switches to alarm');
    $history = $alarm->GetEventHistory();
    $lastEvent = json_decode($history, true, 512, JSON_THROW_ON_ERROR)[0];
    check('External alarm: Integration camera', $lastEvent['Source'], 'OpenHomeAlarm records the configured external source');
    check(204, $post('@81006', $now), 'A repeated confirmed alarm is acknowledged');
    check($history, $alarm->GetEventHistory(), 'A repeated alert does not create another alarm');
}
