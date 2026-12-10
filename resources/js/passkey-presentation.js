import {
    NotSupportedError,
    UserCancelledError,
    PasskeyExistsError,
    InvalidDomainError,
} from "@laravel/passkeys";

export function resolvePasskeyError(error, messages) {
    if (error instanceof UserCancelledError) {
        return null;
    }

    if (error instanceof NotSupportedError) {
        return messages.notSupported;
    }

    if (error instanceof PasskeyExistsError) {
        return messages.alreadyExists;
    }

    if (error instanceof InvalidDomainError) {
        return messages.invalidDomain;
    }

    return messages.generic;
}

export function formatPasskeyName(browser, os, template) {
    if (!browser || !os) {
        return browser || os || "";
    }

    return template.replace(/:browser|:os/g, (placeholder) =>
        placeholder === ":browser" ? browser : os,
    );
}
