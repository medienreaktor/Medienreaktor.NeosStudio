/** One classic backend module in the legacy-modules menu. */
export interface LegacyModule {
  /** Already translated server-side (into the interface language). */
  label: string
  /** FontAwesome classes, e.g. "fas fa-briefcase". */
  icon: string
  /** Absolute URI of the module inside the classic backend. */
  uri: string
  submodules: Array<Omit<LegacyModule, 'submodules'>>
}

export interface StudioConfig {
  clientId: string
  authorizeEndpoint: string
  tokenEndpoint: string
  /** The Neos API: Neos.Api's operations and the Studio's. */
  apiBase: string
  /** Endpoint of the Studio's own preview action (session-authenticated). */
  previewBase: string
  redirectUri: string
  scopes: string
  /** Mirrors Neos.Neos.userInterface.navigateComponent.nodeTree */
  nodeTree: { loadingDepth: number }
  /** Mirrors ...navigateComponent.structureTree; loadingDepth 0 = unlimited */
  structureTree: { loadingDepth: number }
  /** The backend user's interface language preference (e.g. "en", "de"). */
  interfaceLanguage: string
  /**
   * The interface languages the profile settings offer, in configuration
   * order (Neos.Neos.userInterface.availableLanguages).
   */
  availableLanguages: Array<{ value: string; label: string }>
  /**
   * The backend user's UI mode preference; applied before mount so the shell
   * never flashes the wrong theme. Dark is the Studio default.
   */
  uiMode: 'light' | 'dark' | 'system'
  /**
   * Whether a successful publish (review dialog) celebrates with a confetti
   * burst; mirrors the Medienreaktor.NeosStudio.publishCelebration setting,
   * which an operator can turn off installation-wide.
   */
  publishCelebration: boolean
  /**
   * How content falling back from another dimension gets a variant of its own
   * (the Medienreaktor.NeosStudio.variantCreation setting): explicit - the
   * preview's "Create variant" button, varying the shine-through ancestors
   * along with it - or onEdit, the first edit varying the edited node only,
   * as in the classic Neos UI.
   */
  variantCreation: 'explicit' | 'onEdit'
  /**
   * What the link dialog's anchor picker reads (the links.anchors setting):
   * the property holding a content node's anchor and the one holding its
   * label - an empty label property falls back to the node's label.
   */
  linkAnchors: { property: string; labelProperty: string }
  /** Core endpoint serving the XLIFF labels as JSON (session-authenticated). */
  xliffEndpoint: string
  /**
   * Cache-busting version of the XLIFF bundle (the core's XliffService cache
   * version, renewed on every translation cache flush). null = unversioned.
   */
  xliffVersion: string | null
  /** Classic backend logout (POST, session-authenticated). */
  logoutEndpoint: string
  /**
   * The optional realtime sidecar (a Hocuspocus WebSocket server, see "The
   * realtime sidecar" in the package README). url null = not configured:
   * collaboration falls back to plain HTTP polling, which needs no extra
   * infrastructure.
   */
  realtime: { url: string | null }
  /**
   * The classic backend modules shown in the menu next to the logo -
   * privilege-filtered and label-translated server-side. Empty hides the
   * menu; the enableLegacyModules setting (on by default) controls it.
   */
  legacyModules: LegacyModule[]
}

declare global {
  interface Window {
    __NEOS_STUDIO__?: StudioConfig
  }
}

const fallback: StudioConfig = {
  clientId: 'neos-studio',
  authorizeEndpoint: '/oauth/authorize',
  tokenEndpoint: '/oauth/token',
  apiBase: '/api',
  previewBase: '/neos/studio/preview',
  redirectUri: window.location.origin + '/neos/studio',
  // The real list (every scope of Neos.Api and the Studio API) comes from
  // the StudioController; this fallback only covers reading the Studio API.
  scopes:
    'studio.access.read studio.notifications.read studio.tasks.read studio.previewlinks.read',
  nodeTree: { loadingDepth: 4 },
  structureTree: { loadingDepth: 4 },
  interfaceLanguage: 'en',
  availableLanguages: [{ value: 'en', label: 'English' }],
  uiMode: 'dark',
  publishCelebration: true,
  variantCreation: 'explicit',
  linkAnchors: { property: 'sectionId', labelProperty: 'anchorName' },
  xliffEndpoint: '/neos/xliff.json',
  xliffVersion: null,
  logoutEndpoint: '/neos/logout',
  realtime: { url: null },
  legacyModules: [],
}

// Merge so a shell built before a config field existed still works.
export const config: StudioConfig = { ...fallback, ...window.__NEOS_STUDIO__ }
