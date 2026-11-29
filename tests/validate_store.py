"""Validate BlueIris JSON files against the public Symcon SDK schemas."""

import json
from pathlib import Path
from urllib.request import urlopen

from jsonschema import Draft7Validator, ValidationError


SCHEMA_URL = "https://www.symcon.de/assets/files/validation"
PUBLISHED_PREFIXES = {
    "SymconBlueIrisCam/module.json": "SymconBlueIrisCam",
    "SymconBlueIrisConfigurator/module.json": "SymconBlueIrisConfigurator",
    "SymconBlueIrisGateway/module.json": "BlueIrisGateway",
    "SymconBlueIrisSystem/module.json": "SymconBlueIrisSystem",
}


def known_schema_difference(file: str, error: ValidationError) -> str | None:
    if (file, error.json_path, error.validator, error.instance) == (
        "library.json", "$.compatibility.version", "enum", "9.0"
    ):
        return "the published compatibility enum ends at Symcon 6.2"

    # The SDK permits letters and digits. The existing public PHP wrappers
    # use mixed-case prefixes, which the older schema rejects.
    if (
        file in PUBLISHED_PREFIXES
        and error.json_path == "$.prefix"
        and error.validator == "pattern"
        and error.validator_value == "^[A-Z0-9]+$"
        and error.instance == PUBLISHED_PREFIXES[file]
    ):
        return "the published PHP prefix is validated by validate_structure.php"
    return None


def main() -> int:
    root = Path(__file__).resolve().parents[1]
    modules = sorted(path.parent for path in root.glob("*/module.json"))
    if not modules:
        raise SystemExit("No Symcon module manifests were found.")

    files_by_schema = {
        "library": [root / "library.json"],
        "module": [module / "module.json" for module in modules],
        "form": [module / "form.json" for module in modules],
        "locale": [module / "locale.json" for module in modules],
    }
    failures = 0
    checked = 0
    for kind, files in files_by_schema.items():
        with urlopen(f"{SCHEMA_URL}/{kind}Schema.json", timeout=15) as response:
            schema = json.load(response)
        Draft7Validator.check_schema(schema)
        validator = Draft7Validator(schema)
        for path in files:
            file = path.relative_to(root).as_posix()
            for error in validator.iter_errors(json.loads(path.read_text(encoding="utf-8"))):
                difference = known_schema_difference(file, error)
                if difference is None:
                    print(f"{file} {error.json_path}: {error.message}")
                    failures += 1
                else:
                    print(f"{file} {error.json_path}: known schema difference, {difference}.")
            checked += 1

    if failures:
        print(f"Symcon schema validation failed with {failures} error(s).")
        return 1
    print(f"Symcon schema validation passed for {checked} files.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
