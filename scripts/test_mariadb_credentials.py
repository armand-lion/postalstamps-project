"""Veilige wachtwoordvoorziening voor MariaDB-integratietests.

Deze module start geen tests, opent geen databaseverbindingen
en wijzigt de bestaande procesomgeving niet.
"""

from __future__ import annotations

import os
import pwd
import re
import stat

from collections.abc import Mapping
from pathlib import Path


MARIADB_ENABLED_VARIABLE = "RUN_MARIADB_TESTS"
MARIADB_PASSWORD_VARIABLE = "TEST_MARIADB_PASSWORD"

PASSWORD_PATTERN = re.compile(rb"[0-9a-f]{64}\n")
PASSWORD_FILE_SIZE = 65


class MariaDbCredentialsError(RuntimeError):
    """De MariaDB-wachtwoordvoorziening is niet veilig."""


def assert_non_root_execution() -> None:
    """Blokkeer uitvoering met rootrechten."""

    if os.getuid() == 0 or os.geteuid() == 0:
        raise MariaDbCredentialsError(
            "Testbeveiliging: uitvoering als root "
            "is niet toegestaan."
        )

    if os.getuid() != os.geteuid():
        raise MariaDbCredentialsError(
            "Testbeveiliging: afwijkende effectieve "
            "gebruikersidentiteit."
        )


def validate_project_path(project_path: Path) -> Path:
    """Controleer de oorspronkelijke Laravel-projectmap."""

    assert_non_root_execution()

    project = Path(project_path)

    if (
        not project.is_absolute()
        or project.is_symlink()
        or not project.is_dir()
        or project.resolve() != project
    ):
        raise MariaDbCredentialsError(
            "Testbeveiliging: ongeldige projectmap."
        )

    for relative in (
        "artisan",
        "bootstrap/app.php",
        "composer.json",
    ):
        path = project / relative

        if (
            not path.is_file()
            or path.is_symlink()
            or path.resolve() != path
        ):
            raise MariaDbCredentialsError(
                "Testbeveiliging: vereist projectbestand "
                "ontbreekt of is ongeldig."
            )

    return project


def validate_directory(
    path: Path,
    *,
    exact_mode: int | None = None,
) -> None:
    """Controleer maptype, eigenaar, pad en toegangsrechten."""

    if not path.is_absolute():
        raise MariaDbCredentialsError(
            "Testbeveiliging: relatief mappad."
        )

    try:
        info = path.lstat()

        if (
            not stat.S_ISDIR(info.st_mode)
            or path.resolve(strict=True) != path
        ):
            raise MariaDbCredentialsError(
                "Testbeveiliging: ongeldige wachtwoordmap."
            )

    except OSError:
        raise MariaDbCredentialsError(
            "Testbeveiliging: wachtwoordmap "
            "kan niet worden gecontroleerd."
        ) from None

    if info.st_uid != os.getuid():
        raise MariaDbCredentialsError(
            "Testbeveiliging: onjuiste eigenaar "
            "van wachtwoordmap."
        )

    mode = stat.S_IMODE(info.st_mode)

    if mode & 0o022:
        raise MariaDbCredentialsError(
            "Testbeveiliging: wachtwoordmap is "
            "schrijfbaar voor andere gebruikers."
        )

    if exact_mode is not None and mode != exact_mode:
        raise MariaDbCredentialsError(
            "Testbeveiliging: onjuiste rechten "
            "van wachtwoordmap."
        )


def resolve_password_path(project_path: Path) -> Path:
    """Bepaal het vaste wachtwoordpad buiten de projectmap."""

    project = validate_project_path(project_path)

    try:
        home = Path(
            pwd.getpwuid(os.getuid()).pw_dir
        )

    except KeyError:
        raise MariaDbCredentialsError(
            "Testbeveiliging: persoonlijke map "
            "kan niet worden vastgesteld."
        ) from None

    if Path.home() != home:
        raise MariaDbCredentialsError(
            "Testbeveiliging: afwijkende persoonlijke map."
        )

    config = home / ".config"
    base = config / "postzegels"
    directory = base / "testing"

    validate_directory(home)
    validate_directory(config)
    validate_directory(base, exact_mode=0o700)
    validate_directory(directory, exact_mode=0o700)

    password_path = directory / "mariadb-password"

    if password_path.is_relative_to(project):
        raise MariaDbCredentialsError(
            "Testbeveiliging: wachtwoordbestand "
            "bevindt zich in de projectmap."
        )

    return password_path


def read_mariadb_password(project_path: Path) -> str:
    """Lees uitsluitend het beveiligde MariaDB-testwachtwoord."""

    password_path = resolve_password_path(project_path)

    try:
        before = password_path.lstat()

        if (
            not stat.S_ISREG(before.st_mode)
            or password_path.resolve(strict=True)
                != password_path
        ):
            raise MariaDbCredentialsError(
                "Testbeveiliging: ongeldig wachtwoordbestand."
            )

        descriptor = os.open(
            password_path,
            os.O_RDONLY
            | os.O_NOFOLLOW
            | os.O_NONBLOCK
            | os.O_CLOEXEC,
        )

        with os.fdopen(descriptor, "rb") as handle:
            info = os.fstat(handle.fileno())

            if not stat.S_ISREG(info.st_mode):
                raise MariaDbCredentialsError(
                    "Testbeveiliging: wachtwoordbestand "
                    "is geen regulier bestand."
                )

            if (
                info.st_dev != before.st_dev
                or info.st_ino != before.st_ino
            ):
                raise MariaDbCredentialsError(
                    "Testbeveiliging: wachtwoordbestand "
                    "is tijdens de controle vervangen."
                )

            if info.st_uid != os.getuid():
                raise MariaDbCredentialsError(
                    "Testbeveiliging: onjuiste eigenaar "
                    "van wachtwoordbestand."
                )

            if stat.S_IMODE(info.st_mode) != 0o600:
                raise MariaDbCredentialsError(
                    "Testbeveiliging: wachtwoordbestand "
                    "moet bestandsrechten 600 hebben."
                )

            if info.st_nlink != 1:
                raise MariaDbCredentialsError(
                    "Testbeveiliging: aanvullende hardlinks "
                    "naar wachtwoordbestand."
                )

            if info.st_size != PASSWORD_FILE_SIZE:
                raise MariaDbCredentialsError(
                    "Testbeveiliging: ongeldige grootte "
                    "van wachtwoordbestand."
                )

            content = handle.read(PASSWORD_FILE_SIZE + 1)

            after = os.fstat(handle.fileno())

            if (
                after.st_dev != info.st_dev
                or after.st_ino != info.st_ino
                or after.st_size != info.st_size
                or after.st_mtime_ns != info.st_mtime_ns
                or after.st_ctime_ns != info.st_ctime_ns
                or after.st_uid != info.st_uid
                or after.st_mode != info.st_mode
                or after.st_nlink != info.st_nlink
            ):
                raise MariaDbCredentialsError(
                    "Testbeveiliging: wachtwoordbestand "
                    "is tijdens het lezen gewijzigd."
                )

    except OSError:
        raise MariaDbCredentialsError(
            "Testbeveiliging: wachtwoordbestand "
            "kan niet veilig worden gelezen."
        ) from None

    if PASSWORD_PATTERN.fullmatch(content) is None:
        raise MariaDbCredentialsError(
            "Testbeveiliging: ongeldig formaat "
            "van MariaDB-testwachtwoord."
        )

    return content[:-1].decode("ascii")


def assert_clean_mariadb_environment(
    environment: Mapping[str, str],
) -> None:
    """Blokkeer vooraf ingestelde MariaDB-testvariabelen."""

    for name in (
        MARIADB_ENABLED_VARIABLE,
        MARIADB_PASSWORD_VARIABLE,
    ):
        if name in environment:
            raise MariaDbCredentialsError(
                "Testbeveiliging: vooraf ingestelde "
                f"omgevingsvariabele {name}."
            )


def build_test_environment(
    project_path: Path,
    *,
    enable_mariadb: bool = False,
    base_environment: Mapping[str, str] | None = None,
) -> dict[str, str]:
    """Maak een afzonderlijke omgeving voor een testproces.

    De bovenliggende procesomgeving blijft ongewijzigd.
    Het wachtwoord wordt alleen bij expliciete toestemming gelezen.

    De aanroeper blijft verantwoordelijk voor de overige
    beveiligingscontroles van de centrale teststarter.
    """

    project = validate_project_path(project_path)

    if type(enable_mariadb) is not bool:
        raise MariaDbCredentialsError(
            "Testbeveiliging: ongeldige MariaDB-testmodus."
        )

    assert_clean_mariadb_environment(os.environ)

    environment = dict(
        os.environ
        if base_environment is None
        else base_environment
    )

    assert_clean_mariadb_environment(environment)

    if not enable_mariadb:
        environment[MARIADB_ENABLED_VARIABLE] = "0"

        return environment

    password = read_mariadb_password(project)

    environment[MARIADB_ENABLED_VARIABLE] = "1"
    environment[MARIADB_PASSWORD_VARIABLE] = password

    return environment
