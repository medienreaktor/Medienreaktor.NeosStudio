<?php

declare(strict_types=1);

namespace Medienreaktor\NeosStudio\Controller;

use Medienreaktor\NeosStudio\Domain\Model\VariantCreation;
use Medienreaktor\NeosStudio\Service\PluginBundles;
use Neos\Api\Security\PrivilegeScopes;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\I18n\Locale;
use Neos\Flow\I18n\Translator;
use Neos\Flow\Mvc\Controller\ActionController;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\Flow\Security\Context as SecurityContext;
use Neos\Neos\Controller\Backend\MenuHelper;
use Neos\Neos\Service\UserService;
use Neos\Neos\Service\XliffService;
use Neos\OAuth\Domain\Model\OAuthClient;
use Neos\OAuth\Domain\Repository\OAuthClientRepository;
use Neos\OAuth\Domain\ScopeRegistry;

/**
 * Serves the Neos Studio single-page application and lazily provisions its
 * first-party OAuth client (zero configuration for the operator).
 *
 * The shell requires a logged-in backend user (see Settings.yaml). Once
 * loaded, the SPA performs the authorization-code + PKCE flow against the
 * Neos.OAuth endpoints; because its client is first-party, the consent
 * screen is skipped and the token is obtained silently. The token carries
 * every scope of Neos.Api and the Studio API (studio.*).
 */
class StudioController extends ActionController
{
    private const CLIENT_IDENTIFIER = 'neos-studio';

    #[Flow\Inject]
    protected OAuthClientRepository $clientRepository;

    #[Flow\Inject]
    protected PersistenceManagerInterface $persistenceManager;

    #[Flow\Inject]
    protected UserService $userService;

    #[Flow\Inject]
    protected XliffService $xliffService;

    #[Flow\Inject]
    protected ScopeRegistry $scopeRegistry;

    /**
     * Studio respects the same tree-depth preferences as the classic Neos
     * backend (Neos.Neos.userInterface.navigateComponent.*.loadingDepth).
     * Null when the configuration is absent.
     */
    #[Flow\InjectConfiguration(package: 'Neos.Neos', path: 'userInterface.navigateComponent.nodeTree.loadingDepth')]
    protected ?int $nodeTreeLoadingDepth = null;

    #[Flow\InjectConfiguration(package: 'Neos.Neos', path: 'userInterface.navigateComponent.structureTree.loadingDepth')]
    protected ?int $structureTreeLoadingDepth = null;

    /**
     * Third-party plugin bundles to load into the shell. Each package that
     * extends the Studio contributes an entry here (see Settings.yaml for the
     * schema); the SPA build itself has no knowledge of them.
     *
     * Null when the configuration is absent. This package must not declare
     * an empty default for the path - see Settings.yaml for why an empty
     * array would drop the entries of packages merged before this one.
     *
     * @var array<string, array{javascript?: string, guestJavascript?: string, stylesheet?: string, position?: int}>|null
     */
    #[Flow\InjectConfiguration(path: 'plugins')]
    protected ?array $plugins = null;

    /**
     * WebSocket URL of the optional realtime sidecar (see "The realtime
     * sidecar" in the package README). Null when the configuration is absent.
     */
    #[Flow\InjectConfiguration(path: 'realtime.websocketUrl')]
    protected ?string $realtimeWebsocketUrl = null;

    /**
     * Whether the shell offers the classic backend modules in a menu next to
     * the logo. Null when the configuration is absent, which hides it.
     */
    #[Flow\InjectConfiguration(path: 'enableLegacyModules')]
    protected ?bool $enableLegacyModules = null;

    /**
     * Whether a successful publish (review dialog) celebrates with a confetti
     * burst. Null when the configuration is absent, which keeps it on.
     */
    #[Flow\InjectConfiguration(path: 'publishCelebration')]
    protected ?bool $publishCelebration = null;

    /**
     * How fallback content gets its variant (see VariantCreation). Null when
     * the configuration is absent, which keeps it explicit.
     */
    #[Flow\InjectConfiguration(path: 'variantCreation')]
    protected ?string $variantCreation = null;

    /**
     * The property holding a content node's anchor (its #fragment) and the
     * one holding its label, for the link dialog's anchor picker. Null when
     * the configuration is absent, which keeps the defaults.
     *
     * @var array{property?: string, labelProperty?: string}|null
     */
    #[Flow\InjectConfiguration(path: 'links.anchors')]
    protected ?array $linkAnchors = null;

    /**
     * The classic backend's language picker options (locale identifier =>
     * label) - the profile settings offer the same choice. Null when the
     * configuration is absent.
     *
     * @var array<string, string>|null
     */
    #[Flow\InjectConfiguration(package: 'Neos.Neos', path: 'userInterface.availableLanguages')]
    protected ?array $availableLanguages = null;

    #[Flow\Inject]
    protected MenuHelper $menuHelper;

    #[Flow\Inject]
    protected Translator $translator;

    #[Flow\Inject]
    protected SecurityContext $securityContext;

    public function indexAction(): string
    {
        $uri = $this->request->getHttpRequest()->getUri();
        $origin = $uri->getScheme() . '://' . $uri->getAuthority();
        $redirectUri = $origin . '/neos/studio';

        $this->ensureClient($redirectUri);

        $scopes = implode(' ', $this->scopes());
        $config = [
            'clientId' => self::CLIENT_IDENTIFIER,
            'authorizeEndpoint' => $origin . '/oauth/authorize',
            'tokenEndpoint' => $origin . '/oauth/token',
            'apiBase' => $origin . '/api',
            'previewBase' => $origin . '/neos/studio/preview',
            'redirectUri' => $redirectUri,
            'scopes' => $scopes,
            'nodeTree' => [
                'loadingDepth' => $this->nodeTreeLoadingDepth ?? 4,
            ],
            'structureTree' => [
                // 0 means unlimited, per the Neos.Neos setting's contract
                'loadingDepth' => $this->structureTreeLoadingDepth ?? 4,
            ],
            // Label translations: the SPA loads the core's XLIFF-as-JSON
            // bundle for the backend user's interface language at boot.
            'interfaceLanguage' => $this->userService->getInterfaceLanguage(),
            // The interface languages the profile settings offer (Neos.Api's
            // profile takes any of them but does not list them).
            'availableLanguages' => $this->availableLanguages(),
            // The user's UI mode preference (same value /me/profile serves),
            // injected so the shell can theme itself before the first API
            // roundtrip. Schema-less preference array: coerce out-of-range
            // values to the dark default.
            'uiMode' => $this->uiMode(),
            // Whether a successful publish (review dialog) celebrates with a
            // confetti burst; the publishCelebration setting, off for the whole
            // installation when an operator sets it to false.
            'publishCelebration' => $this->publishCelebration !== false,
            // How content falling back from another dimension gets its
            // variant: explicitly, or on the first edit (variantCreation).
            'variantCreation' => VariantCreation::fromSetting($this->variantCreation)->value,
            // The properties the link dialog's anchor picker reads (see
            // the links.anchors setting).
            'linkAnchors' => $this->linkAnchors(),
            'xliffEndpoint' => $origin . '/neos/xliff.json',
            // The bundle is browser-cached for a week; the classic backend
            // busts that with the XLIFF cache version (renewed on every
            // translation cache flush) - so does the Studio.
            'xliffVersion' => $this->xliffService->getCacheVersion(),
            // The classic backend logout (POST, session-authenticated): ends
            // the Flow session the shell and the silent OAuth flow ride on.
            'logoutEndpoint' => $origin . '/neos/logout',
            // The shell's own API is bearer-authenticated and CSRF-exempt, but
            // a plugin calling a classic session-authenticated backend route
            // needs this as `X-Flow-Csrftoken`, like the classic UI sends it.
            'csrfToken' => $this->securityContext->getCsrfProtectionToken(),
            // Optional realtime sidecar; null keeps collaboration on HTTP
            // polling (no extra infrastructure required).
            'realtime' => [
                'url' => $this->realtimeWebsocketUrl !== '' ? $this->realtimeWebsocketUrl : null,
            ],
            // The classic backend modules for the legacy-modules menu; empty
            // unless enableLegacyModules is set (the shell hides the menu).
            'legacyModules' => $this->legacyModules(),
        ];

        return $this->renderSpa($config);
    }

    /**
     * The links.anchors setting with its defaults filled in.
     *
     * @return array{property: string, labelProperty: string}
     */
    private function linkAnchors(): array
    {
        $anchors = $this->linkAnchors ?? [];
        return [
            'property' => (string)($anchors['property'] ?? 'sectionId'),
            'labelProperty' => (string)($anchors['labelProperty'] ?? 'anchorName'),
        ];
    }

    /**
     * Neos.Neos.userInterface.availableLanguages as a list of options, in
     * configuration order.
     *
     * @return list<array{value: string, label: string}>
     */
    private function availableLanguages(): array
    {
        $options = [];
        foreach ($this->availableLanguages ?? [] as $value => $label) {
            $options[] = ['value' => (string)$value, 'label' => (string)$label];
        }
        return $options;
    }

    /**
     * The backend user's Studio UI mode ("light" | "dark" | "system"), read
     * from the same `studio.uiMode` user preference the /me/profile endpoint
     * manages. Dark is the Studio default.
     */
    private function uiMode(): string
    {
        $uiMode = $this->userService->getUserPreference('studio.uiMode');

        return in_array($uiMode, ['light', 'dark', 'system'], true) ? $uiMode : 'dark';
    }

    /**
     * The classic backend modules for the shell's legacy-modules menu: the
     * same privilege-filtered list the old UI's menu shows, built by the core
     * MenuHelper from the Neos.Neos.modules settings. Labels are translated
     * here (into the backend user's interface language) so the SPA renders
     * them as-is - unlike the Studio's own labels they can come from any
     * package/source and are not guaranteed to be in the XLIFF bundle the
     * shell loads.
     *
     * @return array<int, array{label: string, icon: string, uri: string, submodules: array<int, array{label: string, icon: string, uri: string}>}>
     */
    private function legacyModules(): array
    {
        if ($this->enableLegacyModules !== true) {
            return [];
        }

        $moduleList = $this->menuHelper->buildModuleList($this->controllerContext);

        // 'studio' and 'content' are folded into a synthesized "Content"
        // group heading the menu (see below) instead of appearing as two
        // top-level entries.
        $modules = [];
        $contentGroup = $this->contentGroup($moduleList);
        if ($contentGroup['submodules'] !== []) {
            $modules[] = $contentGroup;
        }
        foreach ($moduleList as $moduleName => $module) {
            if ($moduleName === 'studio' || $moduleName === 'content' || $module['hideInMenu'] === true) {
                continue;
            }
            $submodules = [];
            foreach ($module['submodules'] as $submodule) {
                if ($submodule['hideInMenu'] === true) {
                    continue;
                }
                $submodules[] = [
                    'label' => $this->translateModuleLabel((string)$submodule['label']),
                    'icon' => (string)$submodule['icon'],
                    'uri' => (string)$submodule['uri'],
                ];
            }
            $modules[] = [
                'label' => $this->translateModuleLabel((string)$module['label']),
                'icon' => (string)$module['icon'],
                'uri' => (string)$module['uri'],
                'submodules' => $submodules,
            ];
        }

        return $modules;
    }

    /**
     * The "Content" group heading the legacy-modules menu: "Neos Studio"
     * (this shell's own backend-module entry) plus "Legacy UI" - the classic
     * content module, present only when Neos.Neos.Ui is installed (it
     * registers 'content') and the user's privileges grant it.
     *
     * @param array<string, array<string, mixed>> $moduleList
     * @return array{label: string, icon: string, uri: string, submodules: array<int, array{label: string, icon: string, uri: string}>}
     */
    private function contentGroup(array $moduleList): array
    {
        $submodules = [];
        $studioModule = $moduleList['studio'] ?? null;
        if ($studioModule !== null && $studioModule['hideInMenu'] !== true) {
            $submodules[] = [
                'label' => $this->translateModuleLabel((string)$studioModule['label']),
                'icon' => (string)$studioModule['icon'],
                'uri' => (string)$studioModule['uri'],
            ];
        }
        $contentModule = $moduleList['content'] ?? null;
        if ($contentModule !== null && $contentModule['hideInMenu'] !== true) {
            $submodules[] = [
                'label' => $this->translateModuleLabel('Medienreaktor.NeosStudio:Main:app.legacyUi'),
                'icon' => (string)$contentModule['icon'],
                'uri' => (string)$contentModule['uri'],
            ];
        }

        return [
            // The same label the classic UI's content module carries; it
            // lives in Neos.Neos, so it resolves without Neos.Neos.Ui too.
            'label' => $this->translateModuleLabel('Neos.Neos:Main:content'),
            'icon' => '',
            'uri' => (string)($studioModule['uri'] ?? $contentModule['uri'] ?? ''),
            'submodules' => $submodules,
        ];
    }

    /**
     * Resolve a "Package:Source:trans.unit.id" module label in the backend
     * user's interface language; plain strings (and unresolvable ids) pass
     * through unchanged.
     */
    private function translateModuleLabel(string $label): string
    {
        $parts = explode(':', $label, 3);
        if (count($parts) !== 3) {
            return $label;
        }
        try {
            return $this->translator->translateById(
                $parts[2],
                [],
                null,
                new Locale($this->userService->getInterfaceLanguage()),
                $parts[1],
                $parts[0]
            ) ?? $label;
        } catch (\Exception) {
            return $label;
        }
    }

    /**
     * The scopes the shell requests: all ApiPrivilege targets, Neos.Api's and
     * the Studio API's (studio.*) - what the account may actually do is still
     * decided by its roles.
     *
     * @return list<string>
     */
    private function scopes(): array
    {
        return array_keys($this->scopeRegistry->provider(PrivilegeScopes::class)->scopes());
    }

    private function ensureClient(string $redirectUri): void
    {
        $client = $this->clientRepository->findOneByClientIdentifier(self::CLIENT_IDENTIFIER);
        $scopes = $this->scopes();

        // Keep the redirect URIs and the allowed scopes in sync: a domain the
        // Studio is opened on for the first time has to be allowed, and newly
        // registered scopes must propagate to the existing first-party client
        // or the Studio can never request them. The client is immutable, so a
        // change replaces it - keeping the domains it knew: a multi-site
        // installation serves the Studio on every site's domain, and a client
        // that only knew the latest one would fail the sign-in of everyone
        // working on another.
        $redirectUris = [$redirectUri];
        if ($client !== null) {
            $redirectUriChanged = !in_array($redirectUri, $client->getRedirectUris(), true);
            $redirectUris = array_values(array_unique([...$client->getRedirectUris(), $redirectUri]));
            $scopesChanged = $client->getScopes() !== $scopes;
            if (!$redirectUriChanged && !$scopesChanged) {
                return;
            }
            $this->clientRepository->remove($client);
            $this->persistenceManager->persistAll();
        }

        $this->clientRepository->add(new OAuthClient(
            self::CLIENT_IDENTIFIER,
            'Neos Studio',
            null, // public client, PKCE only
            $redirectUris,
            ['authorization_code', 'refresh_token'],
            $scopes,
            true, // first-party: skip consent
            null, // no account of its own: every token acts as the user who logged in
        ));
        $this->persistenceManager->persistAll();
    }

    /**
     * @param array<string, mixed> $config
     */
    private function renderSpa(array $config): string
    {
        $this->response->setContentType('text/html');
        // Without explicit caching headers Safari heuristically caches the
        // shell - and with it the reference to a hashed bundle that no longer
        // exists after the next deploy (or, worse, a stale bundle it also
        // cached). The shell must always be fetched fresh; the hashed assets
        // it references cache themselves just fine.
        $this->response->setHttpHeader('Cache-Control', 'private, no-store');

        // Use Flow's resource:// stream wrapper - __DIR__ would point at the
        // compiled proxy class in the cache, not at the package.
        $indexFile = 'resource://Medienreaktor.NeosStudio/Public/Studio/index.html';
        $configScript = '<script>window.__NEOS_STUDIO__ = '
            . json_encode($config, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . ';</script>';

        if (!is_file($indexFile)) {
            return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Neos Studio</title>' . $configScript
                . '</head><body style="font-family:system-ui;max-width:40rem;margin:4rem auto">'
                . '<h1>Neos Studio is not built yet</h1>'
                . '<p>Run the frontend build in <code>DistributionPackages/Medienreaktor.NeosStudio</code>:</p>'
                . '<pre>npm install &amp;&amp; npm run build</pre>'
                . '<p>then flush caches and reload.</p></body></html>';
        }

        $html = (string)file_get_contents($indexFile);

        [$pluginStyles, $pluginScripts] = $this->pluginTags();

        // Inject runtime config (and any plugin stylesheets) into <head>...
        $html = preg_replace('/<\/head>/', $configScript . $pluginStyles . '</head>', $html, 1) ?? $html;

        // ...and plugin scripts just before </body>. They are deferred
        // `type="module"` tags placed after the shell's own module, so the
        // shell installs its React + plugin API globals and mounts first, then
        // each plugin registers into the live (observable) registries.
        return preg_replace('/<\/body>/', $pluginScripts . '</body>', $html, 1) ?? $html;
    }

    /**
     * Build the <link> and <script> tags for the configured plugin bundles.
     *
     * @return array{0: string, 1: string} [head stylesheet tags, body script tags]
     */
    private function pluginTags(): array
    {
        $styles = '';
        $scripts = '';
        foreach (PluginBundles::sorted($this->plugins) as $plugin) {
            if (($uri = PluginBundles::resourceUri($plugin['stylesheet'] ?? null)) !== null) {
                $styles .= '<link rel="stylesheet" href="' . htmlspecialchars($uri, ENT_QUOTES) . '">';
            }
            if (($uri = PluginBundles::resourceUri($plugin['javascript'] ?? null)) !== null) {
                $scripts .= '<script type="module" src="' . htmlspecialchars($uri, ENT_QUOTES) . '"></script>';
            }
        }

        return [$styles, $scripts];
    }
}
