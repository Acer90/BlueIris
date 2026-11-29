<?php

declare(strict_types=1);

use BlueIris\DataMessage;

require_once __DIR__ . '/../libs/DataMessage.php';

$root = dirname(__DIR__);
$json = static function (string $file) use ($root): stdClass
{
    $path = $root . '/' . $file;
    $data = is_file($path) ? json_decode(file_get_contents($path), false, 64, JSON_THROW_ON_ERROR) : null;
    if (!$data instanceof stdClass) {
        throw new RuntimeException($file . ' must contain a JSON object.');
    }
    return $data;
};

foreach (['README.md', 'CHANGELOG.md', 'LICENSE', '.gitmodules', '.github/workflows/style.yml', '.github/workflows/tests.yml', 'tests/run.php'] as $file) {
    if (!is_file($root . '/' . $file)) {
        throw new RuntimeException('Missing library file: ' . $file);
    }
}

$library = $json('library.json');
if (($library->id ?? null) !== '{FB2F6C69-06EC-0BAF-E4FF-6B542508086D}'
    || ($library->compatibility->version ?? null) !== '9.0'
    || !is_string($library->version ?? null) || !is_int($library->build ?? null) || !is_int($library->date ?? null)) {
    throw new RuntimeException('Invalid BlueIris library metadata.');
}

$modules = [
    'SymconBlueIrisCam' => ['{5308D185-A3D2-42D0-B6CE-E9D3080CE184}', 'SymconBlueIrisCam', 3,
        [DataMessage::CAMERA_REQUEST], [], [DataMessage::CAMERA_UPDATE]],
    'SymconBlueIrisConfigurator' => ['{3B880DC9-B669-B9A1-A08B-AFE7CF6D9BD9}', 'SymconBlueIrisConfigurator', 4,
        [DataMessage::CONFIGURATOR_REQUEST], [], [DataMessage::CONFIGURATOR_UPDATE]],
    'SymconBlueIrisGateway' => ['{E138AFDC-D1E0-B462-A5E5-AF24F57D4686}', 'BlueIrisGateway', 1, [],
        [DataMessage::CAMERA_UPDATE, DataMessage::CONFIGURATOR_UPDATE, DataMessage::SYSTEM_UPDATE],
        [DataMessage::CAMERA_REQUEST, DataMessage::CONFIGURATOR_REQUEST, DataMessage::SYSTEM_REQUEST]],
    'SymconBlueIrisSystem' => ['{CDFC7E83-C425-E923-9B6F-ECB22F3DFCC9}', 'SymconBlueIrisSystem', 3,
        [DataMessage::SYSTEM_REQUEST], [], [DataMessage::SYSTEM_UPDATE]]
];
$directories = array_map(static fn (string $file): string => basename(dirname($file)), glob($root . '/*/module.json') ?: []);
if ($directories !== array_keys($modules)) {
    throw new RuntimeException('The library must expose its four BlueIris modules.');
}

foreach ($modules as $folder => [$id, $prefix, $type, $parent, $children, $implemented]) {
    $module = $json($folder . '/module.json');
    if (($module->id ?? null) !== $id || ($module->name ?? null) !== $prefix || ($module->prefix ?? null) !== $prefix
        || ($module->type ?? null) !== $type || ($module->parentRequirements ?? null) !== $parent
        || ($module->childRequirements ?? null) !== $children || ($module->implemented ?? null) !== $implemented) {
        throw new RuntimeException($folder . ' has invalid module identity or data flow.');
    }
    $source = $root . '/' . $folder . '/module.php';
    if (!is_file($source) || !preg_match('/\bclass\s+' . $prefix . '\s+extends\s+IPSModule\b/', file_get_contents($source))
        || !is_file($root . '/' . $folder . '/README.md')) {
        throw new RuntimeException($folder . ' needs its module class and documentation.');
    }

    $form = $json($folder . '/form.json');
    if (!is_array($form->elements ?? null) || !is_array($form->actions ?? null) || !is_array($form->status ?? null)) {
        throw new RuntimeException($folder . ' has an invalid configuration form.');
    }
    $locale = $json($folder . '/locale.json');
    $german = $locale->translations->de ?? null;
    if (!$german instanceof stdClass) {
        throw new RuntimeException($folder . ' needs a German translation object.');
    }
}

echo "BlueIris structure checks passed.\n";
