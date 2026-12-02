<?php

declare(strict_types=1);

namespace Medienreaktor\NeosStudio\Controller;

use GuzzleHttp\Psr7\Utils;
use Medienreaktor\NeosStudio\Service\NodeAddresses;
use Medienreaktor\NeosStudio\Service\PluginBundles;
use Neos\ContentRepository\Core\ContentRepository;
use Neos\ContentRepository\Core\Projection\ContentGraph\ContentSubgraphInterface;
use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\FindClosestNodeFilter;
use Neos\ContentRepository\Core\Projection\ContentGraph\VisibilityConstraints;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAddress;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Mvc\Controller\ActionController;
use Neos\Neos\Domain\Model\RenderingMode;
use Neos\Neos\Domain\Service\NodeTypeNameFactory;
use Neos\Neos\Domain\Service\RenderingModeService;
use Neos\Neos\Domain\SubtreeTagging\NeosSubtreeTag;
use Neos\Neos\FrontendRouting\NodeUriBuilderFactory;
use Neos\Neos\View\FusionView;
use Psr\Http\Message\ResponseInterface;

/**
 * Renders a single document for the Studio preview iframe, independent of the
 * Neos.Neos.Ui preview action. The node's complete identity travels as query
 * parameters, named as in Neos.Api: contentRepositoryId, workspaceName,
 * dimensionSpacePoint (as JSON) and nodeAggregateId - so the workspace +
 * dimension combination to preview is always explicit in the URL.
 *
 * The rendering mode is a request parameter instead of a user preference:
 * - "frontend" (default) renders the page without editing markup, including
 *   the disabled nodes the backend user may see
 * - any configured edit/preview mode (e.g. "inPlace") renders with the
 *   content-element metadata markup, which the Studio will need for
 *   click-to-select and in-place editing
 *
 * Access requires a logged-in backend user: the Neos.Neos:Backend session
 * provider covers this controller (see Settings.yaml) and the method
 * privilege below is granted to editors (see Policy.yaml). The iframe is
 * same-origin with the Studio shell, so the session cookie is sent along.
 */
class PreviewController extends ActionController
{
    /**
     * @var string
     */
    protected $defaultViewObjectName = FusionView::class;

    /**
     * @var FusionView
     */
    protected $view;

    #[Flow\Inject]
    protected ContentRepositoryRegistry $contentRepositoryRegistry;

    #[Flow\Inject]
    protected RenderingModeService $renderingModeService;

    #[Flow\Inject]
    protected NodeUriBuilderFactory $nodeUriBuilderFactory;

    /**
     * The configured plugin bundles (see StudioController::$plugins) - their
     * `guestJavascript` extends inline editing in the preview.
     *
     * @var array<string, array{javascript?: string, guestJavascript?: string, stylesheet?: string, position?: int}>|null
     */
    #[Flow\InjectConfiguration(path: 'plugins')]
    protected $plugins;

    /**
     * Opens a document of the live workspace under its public url - the one
     * visitors see, ready to be copied or shared. Only live documents have such
     * a url; everything else, and a live page that has none (hidden, or below a
     * hidden page), falls back to the preview rendering of {@see showAction()}.
     */
    public function liveAction(
        string $contentRepositoryId,
        string $workspaceName,
        string $dimensionSpacePoint,
        string $nodeAggregateId
    ): ResponseInterface|string {
        try {
            $nodeAddress = NodeAddresses::fromArray([
                'contentRepositoryId' => $contentRepositoryId,
                'workspaceName' => $workspaceName,
                'dimensionSpacePoint' => $dimensionSpacePoint,
                'nodeAggregateId' => $nodeAggregateId,
            ]);
        } catch (\Throwable) {
            $this->throwStatus(400, 'The node address could not be parsed.');
        }

        if ($nodeAddress->workspaceName->isLive()) {
            try {
                $uri = $this->nodeUriBuilderFactory->forActionRequest($this->request)->uriFor($nodeAddress);
            } catch (\Neos\Flow\Mvc\Exception\NoMatchingRouteException) {
                $uri = null;
            }
            if ($uri !== null) {
                $this->redirectToUri($uri);
            }
        }

        return $this->showAction($contentRepositoryId, $workspaceName, $dimensionSpacePoint, $nodeAggregateId);
    }

    /**
     * CSRF protection is skipped as in the core's NodeController::previewAction():
     * a form or plugin on the page posts back to this URL and validates its own
     * token in the sub-request; this action itself changes nothing.
     */
    #[Flow\SkipCsrfProtection]
    public function showAction(
        string $contentRepositoryId,
        string $workspaceName,
        string $dimensionSpacePoint,
        string $nodeAggregateId,
        string $mode = RenderingMode::FRONTEND,
        bool $includeDeleted = false
    ): ResponseInterface|string {
        try {
            $renderingMode = $this->renderingModeService->findByName($mode);
        } catch (\Neos\Neos\Domain\Exception) {
            $this->throwStatus(400, sprintf('Unknown rendering mode "%s".', $mode));
        }

        try {
            $nodeAddress = NodeAddresses::fromArray([
                'contentRepositoryId' => $contentRepositoryId,
                'workspaceName' => $workspaceName,
                'dimensionSpacePoint' => $dimensionSpacePoint,
                'nodeAggregateId' => $nodeAggregateId,
            ]);
        } catch (\Throwable) {
            $this->throwStatus(400, 'The node address could not be parsed.');
        }

        $contentRepository = $this->contentRepositoryRegistry->get($nodeAddress->contentRepositoryId);
        // Security-aware subgraph: the CR applies the current user's
        // visibility constraints, so this cannot leak inaccessible content.
        // Backend users see disabled nodes in every mode, as in the classic
        // UI's preview: hidden elements stay editable in place (rendered dimmed
        // by the guest), and a hidden page can be previewed before it goes live.
        $subgraph = $contentRepository->getContentSubgraph(
            $nodeAddress->workspaceName,
            $nodeAddress->dimensionSpacePoint
        );
        $subgraph = $this->withDeletedNodes($contentRepository, $nodeAddress, $subgraph, $includeDeleted);

        $nodeInstance = $subgraph->findNodeById($nodeAddress->aggregateId);
        if ($nodeInstance === null) {
            $this->throwStatus(404, 'The node does not exist in this workspace and dimension or is not visible for the current user.');
        }

        $site = $subgraph->findClosestNode(
            $nodeAddress->aggregateId,
            FindClosestNodeFilter::create(nodeTypes: NodeTypeNameFactory::NAME_SITE)
        );
        if ($site === null) {
            $this->throwStatus(404, 'The node is not located inside a site.');
        }

        // no-store, not no-cache: the preview URL for a document never
        // changes, and Safari serves "no-cache" responses from its HTTP cache
        // without revalidating - a reloaded iframe would show the page as it
        // was before the edit until a hard reload. The page is per-user
        // workspace content anyway; nothing should ever store it.
        $this->response->setHttpHeader('Cache-Control', 'private, no-store');

        $this->view->setOption('renderingModeName', $renderingMode->name);
        $this->view->assignMultiple([
            'value' => $nodeInstance,
            'site' => $site,
        ]);

        if ($renderingMode->isEdit && !$this->view->canRenderWithNodeAndPath()) {
            $this->view->setFusionPath('rawContent');
        }

        // Render here (instead of letting the framework do it) to inject the
        // Studio guest script into edit-mode markup. It rides on the metadata
        // attributes of the existing "inPlace" mode, so no Studio-specific
        // rendering mode (which would surface in the classic UI's edit/preview
        // dropdown) and no Fusion overrides are needed. The classic UI's own
        // guest-frame additions are inert outside its host: Guest.html only
        // aliases window.parent.neos and loads a stylesheet - the interactive
        // guest app is injected by the classic host at runtime, never here.
        $result = $this->view->render();
        $html = $result instanceof ResponseInterface ? (string)$result->getBody() : (string)$result;
        if ($renderingMode->isEdit) {
            $html = $this->injectGuestScript($html);
        } else {
            $html = $this->rewriteDocumentLinks($html, $renderingMode);
        }

        if ($result instanceof ResponseInterface) {
            // A returned response replaces $this->response - re-apply the header.
            return $result
                ->withBody(Utils::streamFor($html))
                ->withHeader('Cache-Control', 'private, no-store');
        }
        return $html;
    }

    /**
     * Renders a DELETED page: deleting a node is a soft removal, so the page is
     * still there, tagged "removed" and therefore invisible to every ordinary
     * read. Showing it is what lets an editor look at what they deleted before
     * restoring it (the Studio's trash bin does exactly that), so the tag - and
     * only that tag - is dropped from the account's own constraints. Without
     * $includeDeleted the subgraph is returned untouched.
     */
    private function withDeletedNodes(
        ContentRepository $contentRepository,
        NodeAddress $nodeAddress,
        ContentSubgraphInterface $subgraph,
        bool $includeDeleted
    ): ContentSubgraphInterface {
        if (!$includeDeleted) {
            return $subgraph;
        }

        return $contentRepository->getContentGraph($nodeAddress->workspaceName)->getSubgraph(
            $nodeAddress->dimensionSpacePoint,
            VisibilityConstraints::excludeSubtreeTags(
                $subgraph->getVisibilityConstraints()->excludedSubtreeTags->without(NeosSubtreeTag::removed())
            )
        );
    }

    /**
     * Adds the guest script (click-to-select, inline editing, host bridge)
     * to a rendered edit-mode page. The script is built by the Studio
     * frontend build (vite.guest.config.ts) with a stable filename.
     *
     * The plugins' guest bundles (`guestJavascript`: rich text extensions for
     * inline editing, which runs in this page's window, not the shell's)
     * follow it as module scripts. Those are deferred: they run after the
     * guest script has published its plugin API and before DOMContentLoaded,
     * on which it mounts the editors - so their extensions are registered
     * in time for the first editors.
     */
    private function injectGuestScript(string $html): string
    {
        $scriptFile = 'resource://Medienreaktor.NeosStudio/Public/Studio/guest.js';
        if (!is_file($scriptFile)) {
            return $html;
        }
        // Same static publishing target the SPA build uses as its base URL
        // (see vite.config.ts); mtime busts browser caches across rebuilds.
        $scriptUri = '/_Resources/Static/Packages/Medienreaktor.NeosStudio/Studio/guest.js?v=' . filemtime($scriptFile);
        $scriptTag = '<script src="' . htmlspecialchars($scriptUri, ENT_QUOTES) . '"></script>';
        foreach (PluginBundles::sorted($this->plugins) as $plugin) {
            if (($uri = PluginBundles::resourceUri($plugin['guestJavascript'] ?? null)) !== null) {
                $scriptTag .= '<script type="module" src="' . htmlspecialchars($uri, ENT_QUOTES) . '"></script>';
            }
        }

        $bodyEnd = strripos($html, '</body>');
        return $bodyEnd === false
            ? $html . $scriptTag
            : substr_replace($html, $scriptTag, $bodyEnd, 0);
    }

    /**
     * Points the document links of a rendered page back at this action.
     *
     * Outside the live workspace the core NodeUriBuilder resolves every document
     * link to Neos' own preview action, and that action takes its rendering mode
     * from the user's "editPreviewMode" preference - which defaults to an editing
     * mode. Following a link out of the preview opened in a new tab therefore
     * lands on edit-mode markup, where a site commonly renders its links as plain
     * elements so that clicking selects instead of navigates: the preview stops
     * being a preview after one click. Rewriting the hrefs keeps navigation here,
     * in the mode the page was requested with.
     *
     * Edit mode is deliberately left alone - there the guest script recognizes
     * those very links (it navigates the shell instead of the iframe).
     */
    private function rewriteDocumentLinks(string $html, RenderingMode $renderingMode): string
    {
        return (string)preg_replace_callback(
            '/href=(["\'])(.*?)\1/i',
            function (array $match) use ($renderingMode): string {
                $rewritten = $this->rewritePreviewUri(
                    html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5),
                    $renderingMode
                );
                return $rewritten === null
                    ? $match[0]
                    : 'href=' . $match[1] . htmlspecialchars($rewritten, ENT_QUOTES) . $match[1];
            },
            $html
        );
    }

    /**
     * This action's uri for a core preview link, or NULL for anything that is not
     * one - external links, assets, in-page anchors, unparsable node addresses.
     *
     * Only the address differs between the two: core passes it as one JSON
     * "node" parameter, this controller takes its fields as parameters of their
     * own (see NodeAddresses). Every other query parameter is carried over
     * untouched, so a site's own filters survive the hop.
     */
    private function rewritePreviewUri(string $uri, RenderingMode $renderingMode): ?string
    {
        $parts = parse_url($uri);
        if (!is_array($parts) || !isset($parts['path'], $parts['query'])) {
            return null;
        }
        // The same test the guest script applies to decide a link is a document
        // link; "/neos/studio/preview" does not end in it, so already rewritten
        // links are left alone.
        if (!str_ends_with($parts['path'], '/neos/preview')) {
            return null;
        }

        parse_str($parts['query'], $query);
        if (!isset($query['node']) || !is_string($query['node'])) {
            return null;
        }
        try {
            $nodeAddress = NodeAddress::fromJsonString($query['node']);
        } catch (\Throwable) {
            // A link we cannot read is left as it was - a broken address must not
            // cost the whole page.
            return null;
        }

        unset($query['node']);
        $query = NodeAddresses::toArray($nodeAddress) + $query;
        $query['mode'] = $renderingMode->name;

        // Host kept when the original was absolute (the core uri builder forces
        // absolute uris); path mirrors the route in Routes.yaml.
        $host = isset($parts['scheme'], $parts['host'])
            ? $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '')
            : '';

        return $host . '/neos/studio/preview?' . http_build_query($query)
            . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
    }
}
