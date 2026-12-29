// What a real Nextcloud page already has and happy-dom does not.

// Components ask confirm() before deleting; tests spy on it.
for (const name of ['alert', 'confirm', 'prompt']) {
	globalThis[name] ??= () => undefined
}

// Nextcloud core creates the translation registry; @nextcloud/l10n only fills it.
globalThis._oc_l10n_registry_translations ??= {}
globalThis._oc_l10n_registry_plural_functions ??= {}
