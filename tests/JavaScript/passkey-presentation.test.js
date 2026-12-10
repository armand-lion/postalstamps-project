import { test } from "node:test";
import assert from "node:assert/strict";

import {
    PasskeyError,
    NotSupportedError,
    UserCancelledError,
    PasskeyExistsError,
    InvalidDomainError,
} from "@laravel/passkeys";

import {
    resolvePasskeyError,
    formatPasskeyName,
} from "../../resources/js/passkey-presentation.js";

const locales = ["nl", "en", "de", "fr", "es"];

for (const locale of locales) {
    const messages = {
        notSupported: `${locale}: not supported`,
        alreadyExists: `${locale}: already exists`,
        invalidDomain: `${locale}: invalid domain`,
        generic: `${locale}: generic error`,
    };

    test(`${locale}: cancellation remains silent`, () => {
        assert.equal(
            resolvePasskeyError(new UserCancelledError(), messages),
            null,
        );
    });

    test(`${locale}: unsupported browser`, () => {
        assert.equal(
            resolvePasskeyError(new NotSupportedError(), messages),
            messages.notSupported,
        );
    });

    test(`${locale}: existing passkey`, () => {
        assert.equal(
            resolvePasskeyError(new PasskeyExistsError(), messages),
            messages.alreadyExists,
        );
    });

    test(`${locale}: invalid domain`, () => {
        assert.equal(
            resolvePasskeyError(
                new InvalidDomainError("internal.example"),
                messages,
            ),
            messages.invalidDomain,
        );
    });

    test(`${locale}: technical passkey message is not exposed`, () => {
        assert.equal(
            resolvePasskeyError(
                new PasskeyError("Internal technical information"),
                messages,
            ),
            messages.generic,
        );
    });

    test(`${locale}: unknown exception is handled safely`, () => {
        assert.equal(
            resolvePasskeyError(
                new Error("Internal server information"),
                messages,
            ),
            messages.generic,
        );
    });

    test(`${locale}: null and undefined are handled safely`, () => {
        assert.equal(resolvePasskeyError(null, messages), messages.generic);

        assert.equal(
            resolvePasskeyError(undefined, messages),
            messages.generic,
        );
    });

    test(`${locale}: non-error values are handled safely`, () => {
        for (const value of ["Internal information", 123, {}, false]) {
            assert.equal(
                resolvePasskeyError(value, messages),
                messages.generic,
            );
        }
    });
}

const nameTranslations = [
    ["nl", ":browser op :os", "Firefox op Windows"],
    ["en", ":browser on :os", "Firefox on Windows"],
    ["de", ":browser unter :os", "Firefox unter Windows"],
    ["fr", ":browser sous :os", "Firefox sous Windows"],
    ["es", ":browser en :os", "Firefox en Windows"],
];

for (const [locale, template, expected] of nameTranslations) {
    test(`${locale}: localized passkey name`, () => {
        assert.equal(
            formatPasskeyName("Firefox", "Windows", template),
            expected,
        );
    });

    test(`${locale}: browser only`, () => {
        assert.equal(
            formatPasskeyName("Firefox", undefined, template),
            "Firefox",
        );
    });

    test(`${locale}: operating system only`, () => {
        assert.equal(
            formatPasskeyName(undefined, "Windows", template),
            "Windows",
        );
    });

    test(`${locale}: no browser or operating system`, () => {
        assert.equal(formatPasskeyName(undefined, undefined, template), "");
    });
}

test("translated template can reverse placeholder order", () => {
    assert.equal(
        formatPasskeyName("Firefox", "Windows", ":os - :browser"),
        "Windows - Firefox",
    );
});

test("replacement values are not interpreted as placeholders", () => {
    assert.equal(
        formatPasskeyName(":os", "Windows", ":browser on :os"),
        ":os on Windows",
    );
});
