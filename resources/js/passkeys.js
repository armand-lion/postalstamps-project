import { Passkeys } from "@laravel/passkeys";

import {
    resolvePasskeyError,
    formatPasskeyName,
} from "./passkey-presentation.js";

window.Passkeys = Passkeys;

window.PasskeyPresentation = {
    resolveError: resolvePasskeyError,
    formatName: formatPasskeyName,
};

window.dispatchEvent(new CustomEvent("passkeys:ready"));
