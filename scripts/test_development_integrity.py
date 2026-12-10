"""Read-only integrity monitoring for the development environment."""

from __future__ import annotations

import hashlib
import os
import pwd
import stat
import time

from contextlib import contextmanager
from dataclasses import dataclass, field
from pathlib import Path
from types import MappingProxyType
from typing import Iterator, Mapping


READ_BLOCK_SIZE = 1024 * 1024

DIRECTORY_FLAGS = (
    os.O_RDONLY
    | os.O_DIRECTORY
    | os.O_NOFOLLOW
    | os.O_CLOEXEC
)

FILE_FLAGS = (
    os.O_RDONLY
    | os.O_NOFOLLOW
    | os.O_CLOEXEC
    | os.O_NONBLOCK
)


class DevelopmentIntegrityError(RuntimeError):
    """The development environment could not be verified safely."""


@dataclass(frozen=True, slots=True)
class MetadataSignature:
    device: int
    inode: int
    mode: int
    uid: int
    gid: int
    links: int
    size: int
    mtime_ns: int
    ctime_ns: int


@dataclass(frozen=True, slots=True)
class IntegrityEntry:
    kind: str
    metadata: MetadataSignature

    sha256: str | None = field(
        default=None,
        repr=False,
    )

    link_target: str | None = field(
        default=None,
        repr=False,
    )


@dataclass(frozen=True, slots=True)
class IntegritySnapshot:
    project_path: Path = field(repr=False)

    entries: Mapping[str, IntegrityEntry] = field(
        repr=False,
    )

    regular_files: int
    directories: int
    symbolic_links: int
    total_bytes: int
    duration_seconds: float

    @property
    def entry_count(self) -> int:
        return len(self.entries)


@dataclass(frozen=True, slots=True)
class IntegrityDifference:
    path: str = field(repr=False)
    change: str
    changed_fields: tuple[str, ...] = ()


@dataclass(frozen=True, slots=True)
class IntegrityComparison:
    differences: tuple[IntegrityDifference, ...] = field(
        repr=False,
    )

    before_count: int
    after_count: int

    @property
    def unchanged(self) -> bool:
        return not self.differences

    @property
    def added_count(self) -> int:
        return sum(
            difference.change == "added"
            for difference in self.differences
        )

    @property
    def removed_count(self) -> int:
        return sum(
            difference.change == "removed"
            for difference in self.differences
        )

    @property
    def modified_count(self) -> int:
        return sum(
            difference.change == "modified"
            for difference in self.differences
        )


def assert_non_root_execution() -> None:
    if (
        os.getuid() == 0
        or os.geteuid() == 0
        or os.getuid() != os.geteuid()
    ):
        raise DevelopmentIntegrityError(
            "Integriteitscontrole vereist een normale "
            "gebruikersidentiteit."
        )


def validate_project_path(project_path: Path) -> Path:
    assert_non_root_execution()

    if not isinstance(project_path, Path):
        raise DevelopmentIntegrityError(
            "Ongeldig projectpad."
        )

    if not project_path.is_absolute():
        raise DevelopmentIntegrityError(
            "Projectpad moet absoluut zijn."
        )

    try:
        resolved = project_path.resolve(strict=True)

        if resolved != project_path:
            raise DevelopmentIntegrityError(
                "Projectpad moet canoniek zijn."
            )

        info = project_path.lstat()

        if not stat.S_ISDIR(info.st_mode):
            raise DevelopmentIntegrityError(
                "Projectpad is geen reguliere directory."
            )

        if info.st_uid != os.getuid():
            raise DevelopmentIntegrityError(
                "Projectmap heeft een afwijkende eigenaar."
            )

        for relative in (
            "artisan",
            "composer.json",
            "bootstrap/app.php",
        ):
            marker = project_path / relative

            if (
                marker.resolve(strict=True) != marker
                or not stat.S_ISREG(marker.lstat().st_mode)
            ):
                raise DevelopmentIntegrityError(
                    "Ongeldige projectstructuur."
                )

    except OSError:
        raise DevelopmentIntegrityError(
            "Projectmap kon niet veilig worden gevalideerd."
        ) from None

    return project_path


def metadata_signature(
    info: os.stat_result,
) -> MetadataSignature:
    return MetadataSignature(
        device=info.st_dev,
        inode=info.st_ino,
        mode=info.st_mode,
        uid=info.st_uid,
        gid=info.st_gid,
        links=info.st_nlink,
        size=info.st_size,
        mtime_ns=info.st_mtime_ns,
        ctime_ns=info.st_ctime_ns,
    )


def assert_same_metadata(
    before: os.stat_result,
    after: os.stat_result,
) -> None:
    if metadata_signature(before) != metadata_signature(after):
        raise DevelopmentIntegrityError(
            "Bestandssysteemobject gewijzigd tijdens "
            "de integriteitsinventarisatie."
        )


@contextmanager
def open_directory(
    path: Path,
) -> Iterator[int]:
    if not path.is_absolute():
        raise DevelopmentIntegrityError(
            "Directorypad moet absoluut zijn."
        )

    if any(part in (".", "..") for part in path.parts):
        raise DevelopmentIntegrityError(
            "Ongeldige directorycomponent."
        )

    descriptors: list[int] = []

    try:
        descriptors.append(os.open("/", DIRECTORY_FLAGS))

        for component in path.parts[1:]:
            descriptors.append(os.open(
                component,
                DIRECTORY_FLAGS,
                dir_fd=descriptors[-1],
            ))

        yield descriptors[-1]

        for index, component in enumerate(path.parts[1:], 1):
            opened = os.fstat(descriptors[index])
            current = os.stat(
                component,
                dir_fd=descriptors[index - 1],
                follow_symlinks=False,
            )

            if (
                not stat.S_ISDIR(current.st_mode)
                or (opened.st_dev, opened.st_ino)
                != (current.st_dev, current.st_ino)
            ):
                raise DevelopmentIntegrityError(
                    "Directory-identiteit gewijzigd tijdens controle."
                )

    except OSError:
        raise DevelopmentIntegrityError(
            "Directory kon niet veilig worden geopend of gecontroleerd."
        ) from None

    finally:
        for descriptor in reversed(descriptors):
            os.close(descriptor)


def hash_regular_file(
    parent_fd: int,
    name: str,
    expected: os.stat_result,
) -> str:
    descriptor = None

    try:
        descriptor = os.open(
            name,
            FILE_FLAGS,
            dir_fd=parent_fd,
        )

        opened = os.fstat(descriptor)

        if not stat.S_ISREG(opened.st_mode):
            raise DevelopmentIntegrityError(
                "Geopend object is geen regulier bestand."
            )

        assert_same_metadata(expected, opened)

        digest = hashlib.sha256()
        bytes_read = 0

        while True:
            block = os.read(
                descriptor,
                READ_BLOCK_SIZE,
            )

            if not block:
                break

            digest.update(block)
            bytes_read += len(block)

            if bytes_read > opened.st_size:
                raise DevelopmentIntegrityError(
                    "Bestand is gegroeid tijdens het lezen."
                )

        finished = os.fstat(descriptor)

        assert_same_metadata(opened, finished)

        if bytes_read != opened.st_size:
            raise DevelopmentIntegrityError(
                "Onverwachte bestandsgrootte tijdens "
                "de integriteitscontrole."
            )

        current = os.stat(
            name,
            dir_fd=parent_fd,
            follow_symlinks=False,
        )

        assert_same_metadata(finished, current)

        return digest.hexdigest()

    except OSError:
        raise DevelopmentIntegrityError(
            "Bestand kon niet veilig worden gehasht."
        ) from None

    finally:
        if descriptor is not None:
            os.close(descriptor)


def scan_entry(
    parent_fd: int,
    name: str,
    key: str,
    entries: dict[str, IntegrityEntry],
    *,
    root_device: int,
    ancestors: frozenset[tuple[int, int]],
) -> None:
    if (
        not name
        or name in (".", "..")
        or "/" in name
        or "\x00" in name
    ):
        raise DevelopmentIntegrityError(
            "Ongeldige bestandssysteemcomponent."
        )

    if key in entries:
        raise DevelopmentIntegrityError(
            "Dubbele integriteitsregistratie."
        )

    try:
        before = os.stat(
            name,
            dir_fd=parent_fd,
            follow_symlinks=False,
        )

        if before.st_dev != root_device:
            raise DevelopmentIntegrityError(
                "Bestandssysteemgrens aangetroffen."
            )

        if stat.S_ISREG(before.st_mode):
            digest = hash_regular_file(
                parent_fd,
                name,
                before,
            )

            entries[key] = IntegrityEntry(
                kind="file",
                metadata=metadata_signature(before),
                sha256=digest,
            )

        elif stat.S_ISLNK(before.st_mode):
            target = os.readlink(
                name,
                dir_fd=parent_fd,
            )

            after = os.stat(
                name,
                dir_fd=parent_fd,
                follow_symlinks=False,
            )

            assert_same_metadata(before, after)

            entries[key] = IntegrityEntry(
                kind="symlink",
                metadata=metadata_signature(before),
                link_target=target,
            )

        elif stat.S_ISDIR(before.st_mode):
            identity = (
                before.st_dev,
                before.st_ino,
            )

            if identity in ancestors:
                raise DevelopmentIntegrityError(
                    "Recursieve directory-identiteit aangetroffen."
                )

            descriptor = os.open(
                name,
                DIRECTORY_FLAGS,
                dir_fd=parent_fd,
            )

            try:
                opened = os.fstat(descriptor)

                assert_same_metadata(before, opened)

                scan_directory(
                    descriptor,
                    key,
                    entries,
                    root_device=root_device,
                    ancestors=ancestors | {identity},
                )

                finished = os.fstat(descriptor)

                assert_same_metadata(opened, finished)

                current = os.stat(
                    name,
                    dir_fd=parent_fd,
                    follow_symlinks=False,
                )

                assert_same_metadata(finished, current)

            finally:
                os.close(descriptor)

        else:
            raise DevelopmentIntegrityError(
                "Niet-ondersteund bestandstype aangetroffen."
            )

    except OSError:
        raise DevelopmentIntegrityError(
            "Bestandssysteemobject kon niet veilig "
            "worden geïnventariseerd."
        ) from None


def scan_directory(
    descriptor: int,
    key: str,
    entries: dict[str, IntegrityEntry],
    *,
    root_device: int,
    ancestors: frozenset[tuple[int, int]],
) -> None:
    if key in entries:
        raise DevelopmentIntegrityError(
            "Dubbele directoryregistratie."
        )

    try:
        before = os.fstat(descriptor)

        if not stat.S_ISDIR(before.st_mode):
            raise DevelopmentIntegrityError(
                "Ongeldige directorydescriptor."
            )

        if before.st_dev != root_device:
            raise DevelopmentIntegrityError(
                "Directory bevindt zich op een ander bestandssysteem."
            )

        names_before = sorted(
            os.listdir(descriptor)
        )

        for name in names_before:
            child_key = f"{key}/{name}"

            scan_entry(
                descriptor,
                name,
                child_key,
                entries,
                root_device=root_device,
                ancestors=ancestors,
            )

        names_after = sorted(
            os.listdir(descriptor)
        )

        if names_before != names_after:
            raise DevelopmentIntegrityError(
                "Directory-inhoud gewijzigd tijdens "
                "de integriteitscontrole."
            )

        after = os.fstat(descriptor)

        assert_same_metadata(before, after)

        entries[key] = IntegrityEntry(
            kind="directory",
            metadata=metadata_signature(before),
        )

    except OSError:
        raise DevelopmentIntegrityError(
            "Directory-inventarisatie mislukt."
        ) from None


def scan_password_file(
    project_path: Path,
    entries: dict[str, IntegrityEntry],
) -> None:
    try:
        home = Path(
            pwd.getpwuid(os.getuid()).pw_dir
        )

        if Path.home() != home:
            raise DevelopmentIntegrityError(
                "Afwijkende thuisdirectory."
            )

        parent = (
            home
            / ".config"
            / "postzegels"
            / "testing"
        )

        password_path = parent / "mariadb-password"

        if password_path.is_relative_to(project_path):
            raise DevelopmentIntegrityError(
                "Wachtwoordbestand bevindt zich binnen het project."
            )

        with open_directory(home) as home_fd:
            descriptors = [home_fd]
            components = (".config", "postzegels", "testing")
            records = []

            try:
                for index in range(4):
                    if index:
                        descriptors.append(os.open(
                            components[index - 1],
                            DIRECTORY_FLAGS,
                            dir_fd=descriptors[-1],
                        ))

                    info = os.fstat(descriptors[-1])

                    if info.st_uid != os.getuid():
                        raise DevelopmentIntegrityError(
                            "Afwijkende eigenaar van credentialdirectory."
                        )

                    if stat.S_IMODE(info.st_mode) & 0o022:
                        raise DevelopmentIntegrityError(
                            "Onveilige schrijfrechten credentialdirectory."
                        )

                    if index >= 2 and stat.S_IMODE(info.st_mode) != 0o700:
                        raise DevelopmentIntegrityError(
                            "Credentialdirectory vereist rechten 0700."
                        )

                    records.append(info)

                descriptor = descriptors[-1]
                parent_before = records[-1]
                before = os.stat(
                    "mariadb-password",
                    dir_fd=descriptor,
                    follow_symlinks=False,
                )

                if (
                    not stat.S_ISREG(before.st_mode)
                    or before.st_uid != os.getuid()
                    or stat.S_IMODE(before.st_mode) != 0o600
                    or before.st_nlink != 1
                    or before.st_size != 65
                ):
                    raise DevelopmentIntegrityError(
                        "Onveilig MariaDB-wachtwoordbestand."
                    )

                key = "credentials/mariadb-password"
                scan_entry(
                    descriptor,
                    "mariadb-password",
                    key,
                    entries,
                    root_device=parent_before.st_dev,
                    ancestors=frozenset(),
                )

                if entries[key].metadata != metadata_signature(before):
                    raise DevelopmentIntegrityError(
                        "Wachtwoordbestand gewijzigd tijdens controle."
                    )

                assert_same_metadata(before, os.stat(
                    "mariadb-password",
                    dir_fd=descriptor,
                    follow_symlinks=False,
                ))

                home_after = os.fstat(home_fd)
                if (
                    home_after.st_uid != records[0].st_uid
                    or home_after.st_mode != records[0].st_mode
                ):
                    raise DevelopmentIntegrityError(
                        "Thuisdirectory gewijzigd tijdens controle."
                    )

                for index, component in enumerate(components, 1):
                    info = records[index]
                    assert_same_metadata(info, os.fstat(descriptors[index]))
                    assert_same_metadata(info, os.stat(
                        component,
                        dir_fd=descriptors[index - 1],
                        follow_symlinks=False,
                    ))

                    directory_key = "credentials/" + "/".join(components[:index])
                    entries[directory_key] = IntegrityEntry(
                        kind="directory",
                        metadata=metadata_signature(info),
                    )

            finally:
                for descriptor in reversed(descriptors[1:]):
                    os.close(descriptor)

    except (OSError, KeyError):
        raise DevelopmentIntegrityError(
            "Credentialintegriteit kon niet veilig "
            "worden gecontroleerd."
        ) from None


def capture_snapshot(
    project_path: Path,
) -> IntegritySnapshot:
    started = time.monotonic()

    project = validate_project_path(project_path)

    entries: dict[str, IntegrityEntry] = {}

    with open_directory(project) as descriptor:
        root_before = os.fstat(descriptor)

        assert_same_metadata(
            project.lstat(),
            root_before,
        )

        root_identity = (
            root_before.st_dev,
            root_before.st_ino,
        )

        scan_directory(
            descriptor,
            "project",
            entries,
            root_device=root_before.st_dev,
            ancestors=frozenset({root_identity}),
        )

        assert_same_metadata(
            root_before,
            os.fstat(descriptor),
        )

        assert_same_metadata(
            root_before,
            project.lstat(),
        )

        scan_password_file(
            project,
            entries,
        )

        assert_same_metadata(root_before, os.fstat(descriptor))
        assert_same_metadata(root_before, project.lstat())

    regular_files = sum(
        entry.kind == "file"
        for entry in entries.values()
    )

    directories = sum(
        entry.kind == "directory"
        for entry in entries.values()
    )

    symbolic_links = sum(
        entry.kind == "symlink"
        for entry in entries.values()
    )

    total_bytes = sum(
        entry.metadata.size
        for entry in entries.values()
        if entry.kind == "file"
    )

    return IntegritySnapshot(
        project_path=project,
        entries=MappingProxyType(entries),
        regular_files=regular_files,
        directories=directories,
        symbolic_links=symbolic_links,
        total_bytes=total_bytes,
        duration_seconds=time.monotonic() - started,
    )


def compare_snapshots(
    before: IntegritySnapshot,
    after: IntegritySnapshot,
) -> IntegrityComparison:
    if (
        not isinstance(before, IntegritySnapshot)
        or not isinstance(after, IntegritySnapshot)
    ):
        raise DevelopmentIntegrityError(
            "Ongeldige integriteitsmomentopname."
        )

    if before.project_path != after.project_path:
        raise DevelopmentIntegrityError(
            "Momentopnamen behoren niet tot hetzelfde project."
        )

    differences: list[IntegrityDifference] = []

    before_keys = set(before.entries)
    after_keys = set(after.entries)

    for key in sorted(after_keys - before_keys):
        differences.append(
            IntegrityDifference(
                path=key,
                change="added",
            )
        )

    for key in sorted(before_keys - after_keys):
        differences.append(
            IntegrityDifference(
                path=key,
                change="removed",
            )
        )

    for key in sorted(before_keys & after_keys):
        previous = before.entries[key]
        current = after.entries[key]

        if previous == current:
            continue

        changed_fields: list[str] = []

        if previous.kind != current.kind:
            changed_fields.append("kind")

        for name in (
            "device",
            "inode",
            "mode",
            "uid",
            "gid",
            "links",
            "size",
            "mtime_ns",
            "ctime_ns",
        ):
            if (
                getattr(previous.metadata, name)
                != getattr(current.metadata, name)
            ):
                changed_fields.append(name)

        if previous.sha256 != current.sha256:
            changed_fields.append("content")

        if previous.link_target != current.link_target:
            changed_fields.append("link_target")

        differences.append(
            IntegrityDifference(
                path=key,
                change="modified",
                changed_fields=tuple(changed_fields),
            )
        )

    return IntegrityComparison(
        differences=tuple(differences),
        before_count=before.entry_count,
        after_count=after.entry_count,
    )


def protected_category(path: str) -> str:
    if path.startswith("credentials/"):
        return "MariaDB-credentials"

    if path == "project":
        return "Projecthoofdmap"

    relative = path.removeprefix("project/")
    first = relative.split("/", 1)[0]

    if first.startswith(".env"):
        return "Omgevingsbestanden"

    if first.endswith(".sql"):
        return "SQL-back-ups"

    if first == "storage":
        return "Ontwikkelopslag"

    if first == ".git":
        return "Git-repository"

    if first == "vendor":
        return "Composer-afhankelijkheden"

    if first == "node_modules":
        return "NPM-afhankelijkheden"

    if first == "public":
        return "Publieke projectbestanden"

    if first == "bootstrap":
        return "Bootstrapbestanden"

    return "Overige projectbestanden"


def format_integrity_report(
    comparison: IntegrityComparison,
) -> str:
    lines = [
        "===== ONTWIKKELINTEGRITEIT =====",
        f"Objecten vooraf: {comparison.before_count}",
        f"Objecten achteraf: {comparison.after_count}",
        f"Toegevoegd: {comparison.added_count}",
        f"Verwijderd: {comparison.removed_count}",
        f"Gewijzigd: {comparison.modified_count}",
    ]

    if comparison.unchanged:
        lines.append(
            "PASS: alle beschermde objecten ongewijzigd."
        )

        return "\n".join(lines)

    grouped: dict[tuple[str, str], int] = {}

    for difference in comparison.differences:
        category = protected_category(difference.path)

        key = (
            category,
            difference.change,
        )

        grouped[key] = grouped.get(key, 0) + 1

    labels = {
        "added": "toegevoegd",
        "removed": "verwijderd",
        "modified": "gewijzigd",
    }

    for (category, change), count in sorted(grouped.items()):
        lines.append(
            f"AFWIJKING: {category}: "
            f"{count} {labels[change]}"
        )

    lines.append(
        "FAIL: ontwikkelintegriteit niet behouden."
    )

    return "\n".join(lines)


def assert_unchanged(
    before: IntegritySnapshot,
    after: IntegritySnapshot,
) -> IntegrityComparison:
    comparison = compare_snapshots(
        before,
        after,
    )

    if not comparison.unchanged:
        raise DevelopmentIntegrityError(
            format_integrity_report(comparison)
        )

    return comparison
