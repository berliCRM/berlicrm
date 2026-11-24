#!/usr/bin/env python3
"""Verify that installable package files match tracked runtime files."""

from __future__ import annotations

import io
import subprocess
import sys
import zipfile
from pathlib import Path
from xml.etree import ElementTree


PROJECT_ROOT = Path(__file__).resolve().parents[2]
PACKAGE_DIRECTORIES = (
    PROJECT_ROOT / "packages/vtiger/mandatory",
    PROJECT_ROOT / "packages/vtiger/optional",
)
HEAD_CONTENTS: dict[str, bytes] = {}


def tracked_content(path: str) -> bytes:
    if path not in HEAD_CONTENTS:
        HEAD_CONTENTS[path] = subprocess.check_output(
            ["git", "-C", str(PROJECT_ROOT), "show", f"HEAD:{path}"]
        )
    return HEAD_CONTENTS[path]


def manifest_value(manifest: ElementTree.Element, name: str) -> str:
    element = manifest.find(name)
    return "" if element is None or element.text is None else element.text.strip()


def runtime_path(entry: str, module: str, package_type: str, prefix: str) -> str | None:
    entry = entry.replace("\\", "/").lstrip("./")
    if not entry or entry.endswith("/") or entry == "manifest.xml":
        return None

    if package_type.lower() == "language":
        if entry.startswith("modules/"):
            return f"languages/{prefix}/{entry[len('modules/'):]}"
        return None

    mappings = (
        ("settings/templates/", f"layouts/vlayout/modules/Settings/{module}/"),
        ("settings/actions/", f"modules/Settings/{module}/actions/"),
        ("settings/views/", f"modules/Settings/{module}/views/"),
        ("settings/models/", f"modules/Settings/{module}/models/"),
        ("settings/connectors/", f"modules/Settings/{module}/connectors/"),
        ("settings/libraries/", f"modules/Settings/{module}/libraries/"),
        ("templates/", f"layouts/vlayout/modules/{module}/"),
        ("cron/", f"cron/modules/{module}/"),
        ("languages/", "languages/"),
        (f"modules/{module}/", f"modules/{module}/"),
        ("layouts/", "layouts/"),
    )
    for source, destination in mappings:
        if entry.startswith(source):
            return destination + entry[len(source):]

    if entry == f"{module}.png":
        return f"layouts/vlayout/skins/images/{module}.png"
    return None


def inspect_archive(
    archive_label: str,
    archive_data: bytes,
    tracked_files: set[str],
    top_source: str,
    inside_bundle: bool = False,
) -> tuple[list[str], list[str]]:
    mismatches: list[str] = []
    errors: list[str] = []

    try:
        archive = zipfile.ZipFile(io.BytesIO(archive_data))
    except zipfile.BadZipFile as exception:
        return mismatches, [f"{archive_label}: invalid ZIP: {exception}"]

    with archive:
        if "manifest.xml" not in archive.namelist():
            # Such archives are ignored by Vtiger_Package::getModuleNameFromZip(), too.
            return mismatches, errors

        try:
            manifest = ElementTree.fromstring(archive.read("manifest.xml"))
        except ElementTree.ParseError as exception:
            return mismatches, [f"{archive_label}: invalid manifest.xml: {exception}"]

        module = manifest_value(manifest, "name")
        package_type = manifest_value(manifest, "type")
        prefix = manifest_value(manifest, "prefix")

        if manifest_value(manifest, "modulebundle").lower() == "true":
            for filepath in manifest.findall(".//modulelist/dependent_module/filepath"):
                nested_name = "" if filepath.text is None else filepath.text.strip()
                if not nested_name:
                    continue
                if nested_name not in archive.namelist():
                    errors.append(f"{archive_label}: missing bundled archive {nested_name}")
                    continue
                nested_mismatches, nested_errors = inspect_archive(
                    f"{archive_label}!{nested_name}",
                    archive.read(nested_name),
                    tracked_files,
                    top_source,
                    True,
                )
                mismatches.extend(nested_mismatches)
                errors.extend(nested_errors)
            return mismatches, errors

        for entry in archive.infolist():
            target = runtime_path(entry.filename, module, package_type, prefix)
            if target is None or target not in tracked_files:
                continue

            canonical = tracked_content(target)
            if archive.read(entry) != canonical:
                mismatches.append(f"{archive_label}:{entry.filename} -> {target}")

            source_base = PROJECT_ROOT / "pkg/vtiger/modules"
            if inside_bundle:
                source_base = source_base / top_source / module
            else:
                source_base = source_base / module
            source_file = source_base / entry.filename
            if not source_file.is_file():
                errors.append(
                    f"{archive_label}:{entry.filename}: missing package source "
                    f"{source_file.relative_to(PROJECT_ROOT)}"
                )
            elif source_file.read_bytes() != canonical:
                mismatches.append(
                    f"{source_file.relative_to(PROJECT_ROOT)} -> {target}"
                )

    return mismatches, errors


def main() -> int:
    tracked_output = subprocess.check_output(
        ["git", "-C", str(PROJECT_ROOT), "ls-files", "-z"]
    )
    tracked_files = {
        path.decode("utf-8", errors="surrogateescape")
        for path in tracked_output.split(b"\0")
        if path
    }

    mismatches: list[str] = []
    errors: list[str] = []
    for package_directory in PACKAGE_DIRECTORIES:
        for package in sorted(package_directory.glob("*.zip")):
            package_mismatches, package_errors = inspect_archive(
                str(package.relative_to(PROJECT_ROOT)),
                package.read_bytes(),
                tracked_files,
                package.stem,
            )
            mismatches.extend(package_mismatches)
            errors.extend(package_errors)

    for error in errors:
        print(f"ERROR: {error}", file=sys.stderr)
    for mismatch in mismatches:
        print(f"MISMATCH: {mismatch}", file=sys.stderr)

    if errors or mismatches:
        print(
            f"Package consistency failed: {len(mismatches)} mismatch(es), "
            f"{len(errors)} error(s).",
            file=sys.stderr,
        )
        return 1

    print("Package consistency passed: all packaged tracked files match the runtime tree.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
