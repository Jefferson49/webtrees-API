<?php

/**
 * webtrees: online genealogy
 * Copyright (C) 2026 webtrees development team
 *                    <http://webtrees.net>
 *
 * CustomModuleManager (webtrees custom module):
 * Copyright (C) 2026 Markus Hemprich
 *                    <http://www.familienforschung-hemprich.de>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 *
 *
 * webtrees API
 *
 * A webtrees(https://webtrees.net) 2.2 custom module to provide an API for webtrees
 *
 */


declare(strict_types=1);

namespace Jefferson49\Webtrees\Module\WebtreesApi;

use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Html;
use Fisharebest\Webtrees\Http\Middleware\AuthAdministrator;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\ModuleConfigInterface;
use Fisharebest\Webtrees\Module\ModuleConfigTrait;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\MediaFileService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Validator;
use Fisharebest\Webtrees\Webtrees;
use Fisharebest\Webtrees\View;
use Jefferson49\Webtrees\Helpers\Authorization;
use Jefferson49\Webtrees\Helpers\Functions;
use Jefferson49\Webtrees\Log\CustomModuleLogInterface;
use Jefferson49\Webtrees\Module\ModuleCustomTrait;
use Jefferson49\Webtrees\Module\WebtreesApi\Exceptions\Oauth2KeysException;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Middleware\ApiPermission;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Middleware\ApiSession;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Middleware\ExtendedImportExport;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Middleware\Login;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Middleware\McpPermission;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Middleware\OAuth2AccessToken;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Middleware\OAuth2Authorization;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Middleware\McpProtocol;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Middleware\OAuth2Initialization;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Middleware\ProcessApi;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Middleware\RequireHttps;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\AccessToken;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\AddChildToFamily;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\AddChildToIndividual;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\AddParentToIndividual;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\AddSpouseToFamily;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\AddSpouseToIndividual;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\AddUnlinkedRecord;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\AuthorizationServerMetadata;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\AuthorizationServerResponse;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\ConvertGedcom;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\CreateKeysModal;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\CreateKeysAction;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\CreateTokenAction;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\CreateTokenModal;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\CreateTree;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\DeleteClient;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\DeleteRecord;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\EditClientAction;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\EditClientModal;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\ExportTree;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\Gedbas\PersonData;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\Gedbas\SearchSimple;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\GetRecord;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\ImportTree;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\LinkChildToFamily;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\LinkSpouseToIndividual;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\ListMediaFiles;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\ListPlaceCoordinates;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\McpTool;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\MergeTrees;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\ModifyPlaceCoordinates;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\ModifyRecord;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\ProtectedResourceMetadataHandler;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\RevokeToken;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\RenumberXrefs;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\SearchGeneral;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\Trees;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\TestApi;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\UploadMediaFile;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\RequestHandlers\WebtreesVersion;
use Jefferson49\Webtrees\Module\WebtreesApi\Http\Validation\MediaUploadValidator;
use Jefferson49\Webtrees\Module\WebtreesApi\OAuth2\Repositories\ClientRepository;
use Jefferson49\Webtrees\Module\WebtreesApi\OAuth2\Repositories\ScopeRepository;
use Jefferson49\Webtrees\Module\WebtreesApi\OAuth2\Repositories\AccessTokenRepository;
use League\Flysystem\FilesystemReader;
use League\Flysystem\StorageAttributes;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Grant\ClientCredentialsGrant;
use League\OAuth2\Server\ResourceServer;
use OpenApi\Attributes as OA;
use OpenApi\Generator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use DateInterval;
use RuntimeException;
use Throwable;

use function boolval;


#[OA\OpenApi(openapi: OA\OpenApi::VERSION_3_1_0, security: [['bearerAuth' => []]])]
#[OA\Info(
    title: 'webtrees API',
    version: self::CUSTOM_VERSION,
)]
#[OA\Tag(
    name: 'webtrees',
    description: 'webtrees API'
)]
#[OA\Server(url: 'https://localhost/webtrees/api', description: 'webtrees server')]
#[OA\SecurityScheme(securityScheme: 'bearerAuth', type: 'http', scheme: 'bearer', description: 'Basic Auth')]

class WebtreesApi extends AbstractModule implements
	ModuleCustomInterface,
	ModuleConfigInterface,
    CustomModuleLogInterface
{
    use ModuleConfigTrait;
    use ModuleCustomTrait;

	// Custom module version
	public const CUSTOM_VERSION = '1.4.0';

	//Github repository
	public const string GITHUB_REPO = 'Jefferson49/webtrees-api';

	//Author of custom module
	public const string CUSTOM_AUTHOR = 'Markus Hemprich';

	// Routes
    public const string ROUTE_MCP                           = '/mcp';
    public const string ROUTE_API                           = '/api';
    public const string ROUTE_OAUTH_SERVER                  = '/oauth';
    public const string ROUTE_OAUTH_TOKEN_ENDPOINT          = '/oauth/token';
    public const string ROUTE_OAUTH_PROTECTED_RESOURCE_MCP  = '/.well-known/oauth-protected-resource' . self::ROUTE_MCP;
    public const string ROUTE_OAUTH_PROTECTED_RESOURCE_API  = '/.well-known/oauth-protected-resource' . self::ROUTE_API;
    public const string ROUTE_OAUTH_SERVER_META_DATA        = '/.well-known/oauth-authorization-server' . self::ROUTE_OAUTH_SERVER;
    public const string ROUTE_EDIT_CLIENT_MODAL             = '/edit-client';
    public const string ROUTE_EDIT_CLIENT_ACTION            = '/edit-client-action';
    public const string ROUTE_DELETE_CLIENT                 = '/delete-client';
    public const string ROUTE_CREATE_TOKEN_MODAL            = '/create-token';
    public const string ROUTE_CREATE_TOKEN_ACTION           = '/create-token-action';
    public const string ROUTE_REVOKE_TOKEN                  = '/revoke-token';
    public const string ROUTE_CREATE_KEYS_MODAL             = '/create-keys';
    public const string ROUTE_CREATE_KEYS_ACTION            = '/create-keys-action';

    // API routes categorized by HTTP method
    public const array API_DELETE_ROUTES = [
        DeleteRecord::class,
    ];
    public const array API_GET_ROUTES = [
        ConvertGedcom::class,
        ExportTree::class,
        GetRecord::class,
        ListMediaFiles::class,
        ListPlaceCoordinates::class,
        PersonData::class,
        SearchGeneral::class,
        SearchSimple::class,
        Trees::class,
        WebtreesVersion::class,
    ];
    public const array API_POST_ROUTES = [
        AddChildToFamily::class,
        AddChildToIndividual::class,
        AddParentToIndividual::class,
        AddSpouseToFamily::class,
        AddSpouseToIndividual::class,
        AddUnlinkedRecord::class,
        CreateTree::class,
        ImportTree::class,
        LinkChildToFamily::class,
        LinkSpouseToIndividual::class,
        MergeTrees::class,
        RenumberXrefs::class,
        UploadMediaFile::class,
    ];
    public const array API_PUT_ROUTES = [
        ModifyPlaceCoordinates::class,
        ModifyRecord::class,
    ];

    // Paths
    public const string PATH_ADD_CHILD_TO_FAMILY      = 'add-child-to-family';
    public const string PATH_ADD_CHILD_TO_INDI        = 'add-child-to-individual';
    public const string PATH_ADD_PARENT_TO_INDI       = 'add-parent-to-individual';
    public const string PATH_ADD_SPOUSE_TO_INDI       = 'add-spouse-to-individual';
    public const string PATH_ADD_SPOUSE_TO_FAMILY     = 'add-spouse-to-family';
    public const string PATH_LINK_CHILD_TO_FAMILY     = 'link-child-to-family';
    public const string PATH_LINK_SPOUSE_TO_INDI      = 'link-spouse-to-individual';
    public const string PATH_GET_VERSION              = 'get-version';
    public const string PATH_SEARCH_GENERAL           = 'search-general';
    public const string PATH_GET_RECORD               = 'get-record';
    public const string PATH_MODIFY_RECORD            = 'modify-record';
    public const string PATH_ADD_UNLINKED_RECORD      = 'add-unlinked-record';
    public const string PATH_DELETE_RECORD            = 'delete-record';
    public const string PATH_GET_TREES                = 'get-trees';
    public const string PATH_TEST_API                 = 'test-api';
    public const string PATH_GEDBAS_SEARCH_SIMPLE     = 'gedbas-search-simple';
    public const string PATH_GEDBAS_PERSON_DATA       = 'gedbas-person-data';
    public const string PATH_IMPORT_TREE              = 'import-tree';
    public const string PATH_EXPORT_TREE              = 'export-tree';
    public const string PATH_CONVERT_GEDCOM           = 'convert-gedcom';
    public const string PATH_CREATE_TREE              = 'create-tree';
    public const string PATH_MERGE_TREES              = 'merge-trees';
    public const string PATH_RENUMBER_XREFS           = 'renumber-xrefs';
    public const string PATH_UPLOAD_MEDIA_FILE        = 'upload-media-file';
    public const string PATH_LIST_MEDIA_FILES         = 'list-media-files';
    public const string PATH_LIST_PLACE_COORDINATES   = 'list-place-coordinates';
    public const string PATH_MODIFY_PLACE_COORDINATES = 'modify-place-coordinates';

    //Prefences, Settings
	public const string PREF_WEBTREES_API_TOKEN              = "webtrees_api_token";
	public const string PREF_USE_HASH                        = "use_hash";
    public const string PREF_USER_ID                         = 'user_id';
    public const string USER_PREF_BEARER_HASH                = 'bearer_token_hash ';
    public const string PREF_OAUTH2_CLIENTS                  = 'oauth2_clients';
    public const string PREF_ACCESS_TOKENS                   = 'access_tokens';
    public const string PREF_PATH_FOR_KEYS                   = 'path_for_keys';
    public const string PREF_ENCRYPTION_KEY                  = 'encryption_key';
    public const string PREF_SWAGGER_USER                    = 'swagger_user';
    public const string PREF_ALLOW_MCP_READ_MEMBER           = 'allow_mcp_read_member';
    public const string PREF_ALLOW_API_WRITE_MEDIA           = 'allow_api_write_media';
    public const string PREF_MEDIA_UPLOAD_ALLOWED_FOLDERS    = 'media_upload_allowed_folders';
    public const string PREF_MEDIA_UPLOAD_ALLOWED_EXTENSIONS = 'media_upload_allowed_extensions';
    public const string PREF_MEDIA_UPLOAD_MAX_FILE_SIZE_MB   = 'media_upload_max_file_size_mb';
    public const string PREF_DEBUGGING_ACTIVATED             = 'debugging_activated';

    //Errors
    public const string ERROR_WEBTREES_ERROR                    = "webtrees error";

    //Other constants
    public const string PRIVATE_KEY_FILE                        = 'private.key';
    public const string PUBLIC_KEY_FILE                         = 'public.key';
    public const string DEFAULT_PATH_FOR_KEYS                   = 'oauth2_server_keys/';
    public const string DEFAULT_MEDIA_UPLOAD_ALLOWED_EXTENSIONS = 'jpg, jpeg, png, gif, webp, tif, tiff, pdf';
    public const int    DEFAULT_MEDIA_UPLOAD_MAX_FILE_SIZE_MB   = 25;
    public const int    ENCRYPTION_KEY_LENGTH                   = 32;
    public const string REGEX_FILE_NAME                         = '[^<>:"\/|?*\r\n]+';
    public const string REQUIRED_IMPORT_EXPORT_VERSION          = '4.2.13';


    /**
     * Constructor
     */
    public function __construct()
    {
        //Caution: Do not use the shared library jefferson47/webtrees-common within __construct(),
        //         because it might result in wrong autoload behavior
    }

    /**
     * {@inheritDoc}
     *
     * @return void
     *
     * @see \Fisharebest\Webtrees\Module\AbstractModule::boot()
     */
    public function boot(): void
    {
        //Register this class in the webtrees container
        //This allows to access the module instance from other places, e.g. views/scripts (->assetUrl)
        Registry::container()->set(self::class, $this);

        $api_middleware = [RequireHttps::class, OAuth2Initialization::class, OAuth2Authorization::class, ApiPermission::class, ApiSession::class, Login::class, ProcessApi::class];
        $mcp_middleware = [RequireHttps::class, OAuth2Initialization::class, OAuth2Authorization::class, McpPermission::class, ApiSession::class, Login::class, McpProtocol::class];

        //Register the routes for the MCP server
        Functions::registerRoute(self::ROUTE_MCP, McpTool::class, null, $mcp_middleware);

        //Register the routes for the protected resource metadata
        Functions::registerRoute(self::ROUTE_OAUTH_PROTECTED_RESOURCE_MCP, ProtectedResourceMetadataHandler::class, null, [RequireHttps::class]);
        Functions::registerRoute(self::ROUTE_OAUTH_PROTECTED_RESOURCE_API, 'oauth_protected_resource_api', ProtectedResourceMetadataHandler::class, [RequireHttps::class]);
        Functions::registerRoute(self::ROUTE_API, 'api', ProtectedResourceMetadataHandler::class, [RequireHttps::class]);

        //Register the routes for the authorization server metadata
        Functions::registerRoute(self::ROUTE_OAUTH_SERVER, AuthorizationServerResponse::class, null, [RequireHttps::class]);
        Functions::registerRoute(self::ROUTE_OAUTH_SERVER_META_DATA, AuthorizationServerMetadata::class, null, [RequireHttps::class]);

        //Register the route for the OAuth token endpoint
        Functions::registerRoute(self::ROUTE_OAUTH_TOKEN_ENDPOINT, AccessToken::class, null, [RequireHttps::class, OAuth2Initialization::class, OAuth2AccessToken::class]);

        //Register the route for the Swagger UI
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_TEST_API, TestApi::class, null, [RequireHttps::class, AuthAdministrator::class]);

        //Register the routes for API requests
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_GET_VERSION, WebtreesVersion::class, null, $api_middleware);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_SEARCH_GENERAL, SearchGeneral::class, null, $api_middleware);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_GET_RECORD, GetRecord::class, null, $api_middleware);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_GET_TREES, Trees::class, null, $api_middleware);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_IMPORT_TREE, ImportTree::class, null, $api_middleware + [ExtendedImportExport::class]);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_EXPORT_TREE, ExportTree::class, null, $api_middleware + [ExtendedImportExport::class]);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_CREATE_TREE, CreateTree::class, null, $api_middleware);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_MERGE_TREES, MergeTrees::class, null, $api_middleware);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_RENUMBER_XREFS, RenumberXrefs::class, null, $api_middleware);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_CONVERT_GEDCOM, ConvertGedcom::class, null, $api_middleware + [ExtendedImportExport::class]);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_ADD_UNLINKED_RECORD, AddUnlinkedRecord::class, null, $api_middleware);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_ADD_CHILD_TO_FAMILY, AddChildToFamily::class, null, $api_middleware);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_ADD_CHILD_TO_INDI, AddChildToIndividual::class, null, $api_middleware);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_ADD_PARENT_TO_INDI, AddParentToIndividual::class, null, $api_middleware);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_ADD_SPOUSE_TO_FAMILY, AddSpouseToFamily::class, null, $api_middleware);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_ADD_SPOUSE_TO_INDI, AddSpouseToIndividual::class, null, $api_middleware);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_LINK_CHILD_TO_FAMILY, LinkChildToFamily::class, null, $api_middleware);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_LINK_SPOUSE_TO_INDI, LinkSpouseToIndividual::class, null, $api_middleware);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_UPLOAD_MEDIA_FILE, UploadMediaFile::class, null, $api_middleware);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_LIST_MEDIA_FILES, ListMediaFiles::class, null, $api_middleware);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_LIST_PLACE_COORDINATES, ListPlaceCoordinates::class, null, $api_middleware);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_GEDBAS_PERSON_DATA, PersonData::class, null, $api_middleware);
        Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_GEDBAS_SEARCH_SIMPLE, SearchSimple::class, null, $api_middleware);

        // Http methods PUT and DELETE need to be registered differently before webtrees 2.3
        if (version_compare(Webtrees::VERSION, '2.3.0', '>=')) {
            Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_MODIFY_PLACE_COORDINATES, ModifyPlaceCoordinates::class, null, $api_middleware);
            Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_MODIFY_RECORD, ModifyRecord::class, null, $api_middleware);
            Functions::registerRoute(self::ROUTE_API . '/' . self::PATH_DELETE_RECORD, DeleteRecord::class, null, $api_middleware);
        }
        else {
            $router = Registry::routeFactory()->routeMap();
            $router
                ->put(ModifyPlaceCoordinates::class,   self::ROUTE_API . '/' . self::PATH_MODIFY_PLACE_COORDINATES)
                ->extras(['middleware' =>  $api_middleware]);
            $router
                ->put(ModifyRecord::class,   self::ROUTE_API . '/' . self::PATH_MODIFY_RECORD)
                ->extras(['middleware' =>  $api_middleware]);
            $router
                ->delete(DeleteRecord::class,   self::ROUTE_API . '/' . self::PATH_DELETE_RECORD)
                ->extras(['middleware' =>  $api_middleware]);
        }

        //Register admin routes for settings and modals
        Functions::registerRoute(self::ROUTE_EDIT_CLIENT_MODAL, EditClientModal::class, null, [AuthAdministrator::class]);
        Functions::registerRoute(self::ROUTE_EDIT_CLIENT_ACTION, EditClientAction::class, null, [AuthAdministrator::class]);
        Functions::registerRoute(self::ROUTE_DELETE_CLIENT, DeleteClient::class, null, [AuthAdministrator::class]);
        Functions::registerRoute(self::ROUTE_CREATE_TOKEN_MODAL, CreateTokenModal::class, null, [AuthAdministrator::class]);
        Functions::registerRoute(self::ROUTE_CREATE_TOKEN_ACTION, CreateTokenAction::class, null, [AuthAdministrator::class]);
        Functions::registerRoute(self::ROUTE_REVOKE_TOKEN, RevokeToken::class, null, [AuthAdministrator::class]);
        Functions::registerRoute(self::ROUTE_CREATE_KEYS_MODAL, CreateKeysModal::class, null, [AuthAdministrator::class]);
        Functions::registerRoute(self::ROUTE_CREATE_KEYS_ACTION, CreateKeysAction::class, null, [AuthAdministrator::class]);

		// Register a namespace for the views.
		View::registerNamespace(self::viewsNamespace(), $this->resourcesFolder() . 'views/');
    }

    /**
     * {@inheritDoc}
     *
     * @return string
     *
     * @see \Fisharebest\Webtrees\Module\AbstractModule::title()
     */
    public function title(): string
    {
        return I18N::translate('webtrees API');
    }

    /**
     * {@inheritDoc}
     *
     * @return string
     *
     * @see \Fisharebest\Webtrees\Module\AbstractModule::description()
     */
    public function description(): string
    {
        /* I18N: Description of the “AncestorsChart” module */
        return I18N::translate('A custom module to provide an API for webtrees.');
    }

    /**
     * Get the prefix for custom module specific logs
     *
     * @return string
     */
    public static function getLogPrefix() : string {
        return 'webtrees-api';
    }

    /**
     * Whether debugging is activated
     *
     * @return bool
     */
    public function debuggingActivated(): bool {
        return boolval($this->getPreference(self::PREF_DEBUGGING_ACTIVATED, '0'));
    }

    /**
     * View module settings in control panel
     *
     * @param ServerRequestInterface $request
     *
     * @return ResponseInterface
     */
    public function getAdminAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        $base_url      = Validator::attributes($request)->string('base_url');
        $pretty_urls   = Validator::attributes($request)->boolean('rewrite_urls', false);
        $path_for_keys = $this->getPreference(self::PREF_PATH_FOR_KEYS, str_replace('\\', '/', Registry::filesystem()->dataName()) . self::DEFAULT_PATH_FOR_KEYS);

        $user_list = self::getUserList();

        // Initialize the OAuth2 server
        $error_message = '';
        try  {
            $this->initializeKeys();
            $this->initializeOauth2Server();
        }
        catch (Oauth2KeysException $e) {
            $error_message = I18N::translate($e->getMessage());
        }

        $access_token_repository = Registry::container()->get(AccessTokenRepository::class);
        $client_repository       = Registry::container()->get(ClientRepository::class);
        $scope_repository        = Registry::container()->get(ScopeRepository::class);
        $allow_mcp_read_member   = boolval($this->getPreference(self::PREF_ALLOW_MCP_READ_MEMBER, '0'));
        $allow_api_write_media   = boolval($this->getPreference(self::PREF_ALLOW_API_WRITE_MEDIA, '0'));
        $media_upload_allowed_folders  = $this->parseStoredAllowedFolders($this->getPreference(self::PREF_MEDIA_UPLOAD_ALLOWED_FOLDERS, ''));
        $media_upload_folder_options   = $this->getMediaUploadFolderOptions($media_upload_allowed_folders);
        $media_upload_allowed_exts     = MediaUploadValidator::parseAllowedExtensions($this->getPreference(self::PREF_MEDIA_UPLOAD_ALLOWED_EXTENSIONS, self::DEFAULT_MEDIA_UPLOAD_ALLOWED_EXTENSIONS));
        $media_upload_ext_options      = $this->getMediaUploadExtensionOptions($media_upload_allowed_exts);
        $media_upload_max_file_size_mb = (int) $this->getPreference(self::PREF_MEDIA_UPLOAD_MAX_FILE_SIZE_MB, (string) self::DEFAULT_MEDIA_UPLOAD_MAX_FILE_SIZE_MB);

        $php_max_upload_filesize = '';
        try {
            /** @var MediaFileService $media_file_service */
            $media_file_service      = Registry::container()->get(MediaFileService::class);
            $php_max_upload_filesize = $media_file_service->maxUploadFilesize();
        }
        catch (Throwable) {
            $php_max_upload_filesize = '';
        }

        return $this->viewResponse(
            self::viewsNamespace() . '::settings',
            [
                'title'                       => $this->title(),
                'pretty_urls'                 => $pretty_urls,
                'webtrees_api_url'            => self::getWebtreesUrl($request, false) . self::ROUTE_API,
                'pretty_webtrees_api_url'     => self::getWebtreesUrl($request, true)  . self::ROUTE_API,
                'mcp_url'                     => self::getWebtreesUrl($request, false) . self::ROUTE_MCP,
                'pretty_mcp_url'              => self::getWebtreesUrl($request, true)  . self::ROUTE_MCP,
                'access_token_url'            => self::getWebtreesUrl($request, false) . self::ROUTE_OAUTH_TOKEN_ENDPOINT,
                'pretty_access_token_url'     => self::getWebtreesUrl($request, true)  . self::ROUTE_OAUTH_TOKEN_ENDPOINT,
                'user_list'                   => $user_list,
                'swagger_user'                => (int) $this->getPreference(self::PREF_SWAGGER_USER, (string) array_key_first($user_list)),
                'clients'                     => $client_repository->getClients(),
                'access_token_repository'     => $access_token_repository,
                'access_tokens'               => $access_token_repository->getAccessTokens(),
                'scope_identifiers'           => $scope_repository::getScopeIdentifiers(true, true, $allow_mcp_read_member, true, $allow_api_write_media),
                'encryption_key'              => $this->getPreference(self::PREF_ENCRYPTION_KEY, ''),
                'path_for_keys'               => $path_for_keys,
                'public_key_path'             => $path_for_keys . self::PUBLIC_KEY_FILE,
                'private_key_path'            => $path_for_keys . self::PRIVATE_KEY_FILE,
                'error_message'               => $error_message,
                'allow_mcp_read_member'       => $allow_mcp_read_member,
                'allow_api_write_media'       => $allow_api_write_media,
                'media_upload_allowed_folders'    => $media_upload_allowed_folders,
                'media_upload_folder_options'     => $media_upload_folder_options,
                'media_upload_allowed_extensions' => $media_upload_allowed_exts,
                'media_upload_extension_options'  => $media_upload_ext_options,
                'media_upload_max_file_size_mb'   => $media_upload_max_file_size_mb,
                'php_max_upload_filesize'         => $php_max_upload_filesize,
                'debugging_activated'         => boolval($this->getPreference(self::PREF_DEBUGGING_ACTIVATED, '0')),
            ]
        );
    }

    /**
     * Save module settings after returning from control panel
     *
     * @param ServerRequestInterface $request
     *
     * @return ResponseInterface
     */
    public function postAdminAction(ServerRequestInterface $request): ResponseInterface
    {
        $save                  = Validator::parsedBody($request)->string('save', '');
        $path_for_keys         = Validator::parsedBody($request)->string(self::PREF_PATH_FOR_KEYS, str_replace('\\', '/', Registry::filesystem()->dataName()) . self::DEFAULT_PATH_FOR_KEYS);
        $allow_mcp_read_member = Validator::parsedBody($request)->boolean(self::PREF_ALLOW_MCP_READ_MEMBER, false);
        $allow_api_write_media = Validator::parsedBody($request)->boolean(self::PREF_ALLOW_API_WRITE_MEDIA, false);
        $allowed_folders_input = Validator::parsedBody($request)->array(self::PREF_MEDIA_UPLOAD_ALLOWED_FOLDERS);
        $media_upload_allowed_folders  = implode(', ', $this->parseStoredAllowedFolders(implode(', ', array_map('strval', $allowed_folders_input))));
        $allowed_exts_input            = Validator::parsedBody($request)->array(self::PREF_MEDIA_UPLOAD_ALLOWED_EXTENSIONS);
        $media_upload_allowed_exts     = implode(', ', MediaUploadValidator::parseAllowedExtensions(implode(', ', array_map('strval', $allowed_exts_input))));
        $media_upload_max_file_size_mb = Validator::parsedBody($request)->integer(self::PREF_MEDIA_UPLOAD_MAX_FILE_SIZE_MB, self::DEFAULT_MEDIA_UPLOAD_MAX_FILE_SIZE_MB);
        $swagger_user          = Validator::parsedBody($request)->integer(self::PREF_SWAGGER_USER, (int) array_key_first(self::getUserList()) ?? 0);
        $debugging_activated   = Validator::parsedBody($request)->boolean(self::PREF_DEBUGGING_ACTIVATED, false);

        if ($media_upload_allowed_exts === '') {
            $media_upload_allowed_exts = self::DEFAULT_MEDIA_UPLOAD_ALLOWED_EXTENSIONS;
        }

        $media_upload_max_file_size_mb = max(1, min(512, $media_upload_max_file_size_mb));

        //Save the received settings to the user preferences
        if ($save === '1') {

            // Asure that path ends with slash
            $path_for_keys = str_replace("\\", '/', $path_for_keys);

            if (substr($path_for_keys, -1, 1) !== '/') {
                $path_for_keys .= '/';
            }

            // Save settings to preferences
            if (is_dir($path_for_keys)) {

                $this->setPreference(self::PREF_PATH_FOR_KEYS, $path_for_keys);
		        $this->setPreference(self::PREF_ALLOW_MCP_READ_MEMBER, $allow_mcp_read_member ? '1' : '0');
                $this->setPreference(self::PREF_ALLOW_API_WRITE_MEDIA, $allow_api_write_media ? '1' : '0');
                $this->setPreference(self::PREF_MEDIA_UPLOAD_ALLOWED_FOLDERS, $media_upload_allowed_folders);
                $this->setPreference(self::PREF_MEDIA_UPLOAD_ALLOWED_EXTENSIONS, $media_upload_allowed_exts);
                $this->setPreference(self::PREF_MEDIA_UPLOAD_MAX_FILE_SIZE_MB, (string) $media_upload_max_file_size_mb);
		        $this->setPreference(self::PREF_SWAGGER_USER, (string) $swagger_user);
    			$this->setPreference(self::PREF_DEBUGGING_ACTIVATED, $debugging_activated ? '1' : '0');

                $message = I18N::translate('The preferences for the module "%s" were updated.', $this->title());
                FlashMessages::addMessage($message, 'success');
            }
            else {
                $message = I18N::translate('Could not change path to private/public keys. The directory provided in the path to private/public keys does not exist.');
                FlashMessages::addMessage($message, 'danger');
            }
		}

        return redirect($this->getConfigLink());
    }

    /**
     * Generate an OpenApi JSON file
     *
     * @return void
     */
    public static function generateOpenApiFile(string $api_url): void {

        $json_file   = __DIR__ . '/../resources/OpenApi/OpenApi.json';
        $soure_pathes = [__DIR__ . '/../src/Http', __DIR__ . '/../src/WebtreesApi.php'];

        //Delete file if already existing
        if (file_exists($json_file)) {
            unlink($json_file);
        }

        //Open stream
        if (!$stream = fopen($json_file, "c")) {
            throw new RuntimeException('Cannot open file: ' . $json_file);
        }

        //Create OpenAPi description
        $open_api = Generator::scan($soure_pathes, ['*.php']);
        $json = $open_api->toJson();

        //Patch the base URL
        $json = str_replace('https://localhost/webtrees/api', $api_url, $json);

        //Write to json file
        try {
            fwrite($stream, $json);
        }
        catch (Throwable $th) {
            throw new RuntimeException('Cannot write to file: ' . $json_file);
        }

        return;
    }

    /**
     * Create a a simple user list
     * array: user_id => real_name
     *
     * @return array<int, string>
     */
    public static function getUserList(): array {

        $user_list = [];

        foreach (Functions::getAllUsers() as $user) {
            $user_list[$user->id()] = $user->realName();
        }

        return $user_list;
    }

    /**
     * Parse the stored allowed-folders preference string into normalized select values.
     *
     * @param string $raw_pref
     *
     * @return array<string>
     */
    private function parseStoredAllowedFolders(string $raw_pref): array {

        $entries = MediaUploadValidator::parseAllowedFolders($raw_pref);
        $values  = [];

        foreach ($entries as $entry) {
            $values[] = $entry['tree'] !== null
                ? $entry['tree'] . ':' . $entry['folder']
                : $entry['folder'];
        }

        return $values;
    }

    /**
     * Build selectable options (value => label) for the allowed media upload folders control.
     * Lists tree-wide options (* and .) plus top-level media folders per tree (subfolders of
     * selected folders are permitted automatically; deeper/custom paths can be typed directly).
     *
     * @param array<string> $selected_entries
     *
     * @return array<string, string>
     */
    private function getMediaUploadFolderOptions(array $selected_entries): array {

        $options = [];

        try {
            /** @var TreeService $tree_service */
            $tree_service = Registry::container()->get(TreeService::class);
            $trees        = $tree_service->all();

            // Put tree-wide options (* and .) for all trees first so every tree is immediately visible
            $folder_options  = [];
            $top_level_cache = [];

            foreach ($trees as $tree) {
                $tree_name  = $tree->name();
                $tree_label = $tree->title() . ' (' . $tree_name . ')';

                $options[$tree_name . ':*'] = $tree_label . ' — ' . I18N::translate('all folders');
                $options[$tree_name . ':.'] = $tree_label . ' — ' . I18N::translate('media root only');

                $media_folder_key = MediaUploadValidator::getTreeMediaFolder($tree);

                if (!isset($top_level_cache[$media_folder_key])) {
                    $folders = [];
                    try {
                        $listing = $tree->mediaFilesystem()->listContents('', FilesystemReader::LIST_SHALLOW);
                        foreach ($listing as $attributes) {
                            if (!$attributes instanceof StorageAttributes || !$attributes->isDir()) {
                                continue;
                            }

                            $normalized = trim(strtr($attributes->path(), ['\\' => '/']), '/');
                            if ($normalized !== '' && !MediaUploadValidator::isIgnoredPath($normalized)) {
                                $folders[] = $normalized;
                            }
                        }
                        sort($folders);
                    }
                    catch (Throwable) {
                        // Ignore unreadable media filesystems when rendering admin settings
                    }
                    $top_level_cache[$media_folder_key] = $folders;
                }

                foreach ($top_level_cache[$media_folder_key] as $folder) {
                    $folder_options[$tree_name . ':' . $folder] = $tree_label . ' — ' . $folder;
                }
            }

            $options += $folder_options;
        }
        catch (Throwable) {
            // Fallback if tree/media services are unavailable
        }

        // Preserve any previously saved custom/global entries so they stay visible and editable
        foreach ($selected_entries as $entry) {
            if (!isset($options[$entry])) {
                $options[$entry] = $entry;
            }
        }

        return $options;
    }

    /**
     * Build selectable options (ext => ext) for the allowed media upload extensions control.
     *
     * @param array<string> $selected_extensions
     *
     * @return array<string, string>
     */
    private function getMediaUploadExtensionOptions(array $selected_extensions): array {

        $options = MediaUploadValidator::getSupportedExtensions();

        foreach ($selected_extensions as $ext) {
            if (!isset($options[$ext])) {
                $options[$ext] = $ext;
            }
        }

        return $options;
    }

    /**
     * Create a new encryption key for the OAuth2 server
     *
     * @return void
     *
     * @throws Oauth2KeysException
     */
    private function createNewEncryptionKey($update = false): void {

        $this->setPreference(self::PREF_ENCRYPTION_KEY, Authorization::generateSecurePassword(self::ENCRYPTION_KEY_LENGTH));
    }

    /**
     * Initialize the OAuth2 server keys
     *
     * @return void
     *
     * @throws Oauth2KeysException
     */
    public function initializeKeys(): void {

        $default_path_for_keys = str_replace('\\', '/', Registry::filesystem()->dataName()) . self::DEFAULT_PATH_FOR_KEYS;
        $path_for_keys         = $this->getPreference(self::PREF_PATH_FOR_KEYS, '');

        // Create path for keys, if does not exist
        if ($path_for_keys === '') {
            $path_for_keys = $default_path_for_keys;
            $this->setPreference(self::PREF_PATH_FOR_KEYS, $default_path_for_keys);
        }

        // Initialize default path and keys
        if ($path_for_keys === $default_path_for_keys) {

            // Get the filesystem for the webtrees data directory
            $data_filesystem = Registry::filesystem()->data();

            // Create folder for private/public keys folder, if does not exist
            if (!$data_filesystem->directoryExists(self::DEFAULT_PATH_FOR_KEYS)) {
                try {
                    $data_filesystem->createDirectory(self::DEFAULT_PATH_FOR_KEYS, ['visibility' => 'private']);
                } catch (Throwable $th) {
                    throw new Oauth2KeysException(I18N::translate('Failed to create directory for keys') .': ' . $path_for_keys);
                }
            }

            // If private/public keys do not exist, we generate new ones
            if (    !$data_filesystem->fileExists(self::DEFAULT_PATH_FOR_KEYS . self::PRIVATE_KEY_FILE)
                OR  !$data_filesystem->fileExists(self::DEFAULT_PATH_FOR_KEYS . self::PUBLIC_KEY_FILE) ) {

                $this->createNewKeys();
            }
        }
        elseif (!is_dir($path_for_keys)) {
            throw new Oauth2KeysException(I18N::translate('No access to private/public keys directory') . ': ' . $path_for_keys);
        }
        elseif (!file_exists($path_for_keys . self::PRIVATE_KEY_FILE)) {
            throw new Oauth2KeysException(I18N::translate('Private key file does not exist') . ': ' . $path_for_keys . self::PRIVATE_KEY_FILE);
        }
        elseif (!file_exists($path_for_keys . self::PUBLIC_KEY_FILE)) {
            throw new Oauth2KeysException(I18N::translate('Public key file does not exist') . ': ' . $path_for_keys . self::PUBLIC_KEY_FILE);
        }

        // Generate encryption key, if does not exist
        if ($this->getPreference(self::PREF_ENCRYPTION_KEY, '') === '') {
            $this->createNewEncryptionKey();
        }

        return;
    }

    /**
     * Get the path to the private/public key
     *
     * @param bool $private_key
     *
     * @return string
     */
    public function getKeyPath(bool $private_key): string {

        // Create path for keys, if does not exist
        if ($this->getPreference(self::PREF_PATH_FOR_KEYS, '') === '') {
            $this->setPreference(self::PREF_PATH_FOR_KEYS, str_replace('\\', '/', Registry::filesystem()->dataName()) . self::DEFAULT_PATH_FOR_KEYS);
        }

        $path_for_keys = $this->getPreference(self::PREF_PATH_FOR_KEYS);

        if ($private_key) {
            return $path_for_keys . self::PRIVATE_KEY_FILE;
        }

        return $path_for_keys . self::PUBLIC_KEY_FILE;
    }

    /**
     * Create new private/public keys
     *
     * @return void
     *
     * @throws Oauth2KeysException
     */
    public function createNewKeys(): void {

        $path_for_keys = $this->getPreference(self::PREF_PATH_FOR_KEYS);

        if (!extension_loaded('openssl')) {
            throw new Oauth2KeysException(I18N::translate('Cannot create private/public keys, because the PHP extension openssl is not available. Please install the PHP extension or create public/private keys manually, e.g. by using OpenSSL on the command line.'));
        }

        //Define key configuration
        $config = array(
            "private_key_bits" => 2048,                // Key size in bits (2048 is standard)
            "private_key_type" => OPENSSL_KEYTYPE_RSA, // Key type (RSA)
        );

        // Generate a new private and public key pair with error suppression and retry logic
        $res = @openssl_pkey_new($config);
        $failed_to_create_keys_message =
            I18N::translate('Failed to generate private/public keys') . ': ' . openssl_error_string() . ' ' .
            I18N::translate('Please create public/private keys manually, e.g. by using OpenSSL on the command line. Put the keys into the keys path, which is defined in the module settings.');
        $failed_to_write_key_message = I18N::translate('Failed to write key to the following path');

        if ($res === false) {
            throw new Oauth2KeysException($failed_to_create_keys_message);
        }

        // Extract and save the private key
        if (!openssl_pkey_export($res, $private_key, null, ['private_key_type' => OPENSSL_KEYTYPE_RSA])) {
            throw new Oauth2KeysException($failed_to_create_keys_message);
        }
        try {
            $file = fopen($path_for_keys . self::PRIVATE_KEY_FILE, "w");
            fwrite($file, $private_key);
            fclose($file);
            chmod($path_for_keys . self::PRIVATE_KEY_FILE, 0600);
        } catch (Throwable $th) {
            throw new Oauth2KeysException($failed_to_write_key_message . ': ' . Webtrees::DATA_DIR . $path_for_keys . self::PRIVATE_KEY_FILE);
        }

        // Extract and save the public key
        $key_details = openssl_pkey_get_details($res);
        if ($key_details === false) {
            throw new Oauth2KeysException($failed_to_create_keys_message);
        }

        $public_key = $key_details['key'];
        try {
            $file = fopen($path_for_keys . self::PUBLIC_KEY_FILE, "w");
            fwrite($file, $public_key);
            fclose($file);
            chmod($path_for_keys . self::PUBLIC_KEY_FILE, 0600);
        } catch (Throwable $th) {
            throw new Oauth2KeysException($failed_to_write_key_message . ': ' . Webtrees::DATA_DIR . $path_for_keys . self::PUBLIC_KEY_FILE);
        }

        // If keys were successfully updated, we need to delete all existing access tokens
        $access_token_repository = Registry::container()->get(AccessTokenRepository::class);
        $access_token_repository->resetAccessTokens();

        // Finally, also create a new encryption key
        $this->createNewEncryptionKey();
    }

    /**
     * Initialize the OAuth2 server and its repositories
     *
     * @return void
     *
     * @throws Oauth2KeysException
     */
    public function initializeOauth2Server(): void {

        // Initialize the OAuth2 server repositories
        $clientRepository = new ClientRepository();
        $scopeRepository = new ScopeRepository();
        $accessTokenRepository = new AccessTokenRepository();

        // Path to OAuth2 server keys
        $privateKeyPath = $this->getKeyPath(true);
        $publicKeyPath  = $this->getKeyPath(false);
        $encryptionKey  = $this->getPreference(self::PREF_ENCRYPTION_KEY, '');

        // Setup the OAuth2 authorization server
        try {
            $authorization_server = new AuthorizationServer(
                $clientRepository,
                $accessTokenRepository,
                $scopeRepository,
                $privateKeyPath,
                $encryptionKey
            );
        }
        catch (Throwable $th) {
            throw new Oauth2KeysException(I18N::translate('Error during initialization of the OAuth2 server') . ': ' . $th->getMessage());
        }

        // Enable the client credentials grant on the server
        $authorization_server->enableGrantType(
            new ClientCredentialsGrant(),
            new DateInterval('PT1H') // access tokens will expire after 1 hour
        );

        // Init access token repository
        $accessTokenRepository = new AccessTokenRepository();

        // Setup the resource server
        $resource_server = new ResourceServer(
            $accessTokenRepository,
            $publicKeyPath
        );

        //Register the OAuth2 server resources in the webtrees container
        Registry::container()->set(ResourceServer::class, $resource_server);
        Registry::container()->set(AuthorizationServer::class, $authorization_server);
        Registry::container()->set(AccessTokenRepository::class, $accessTokenRepository);
        Registry::container()->set(ClientRepository::class, $clientRepository);
        Registry::container()->set(ScopeRepository::class, $scopeRepository);
    }

    /**
     * Get the webtrees URL
     *
     * Do not use until webtrees finally decides how to build non-pretty URLs in webtrees 2.3ff
     *
     * @param ServerRequestInterface $request
     * @param ?bool                  $pretty_urls
     *
     * @return string
     */
    public static function getWebtreesUrl(ServerRequestInterface $request, ?bool $pretty_urls = null): string {

        if ($pretty_urls === null) {
            $pretty_urls = Validator::attributes($request)->boolean('rewrite_urls', false);
        }

        $base_url    = Validator::attributes($request)->string('base_url');
        $path        = version_compare(Webtrees::VERSION, '2.3', '>=') ? '' : parse_url($base_url, PHP_URL_PATH) ?? '';
        $parameters  = ['route' => $path];
        $url         = $base_url . '/index.php';

        return $pretty_urls ? $base_url : Html::url($url, $parameters);
    }

    /**
     * Get the webtrees URL using HTTPS
     *
     * @param ServerRequestInterface $request
     *
     * @return string
     */
    public static function getSecureWebtreesUrl(ServerRequestInterface $request): string {

        return preg_replace('/^http:\/\//i', 'https://', self::getWebtreesUrl($request));
    }

    /**
     * Build the WWW-Authenticate header value for MCP (RFC 6750 section 3, RFC 9728 section 5.1)
     *
     * @param ServerRequestInterface $request
     * @param array<string>          $scopes            Scopes supported by the resource
     * @param string|null            $error
     * @param string|null            $error_description
     *
     * @return string
     */
    public static function getMcpWwwAuthenticate(
        ServerRequestInterface $request,
        array $scopes = [],
        ?string $error = null,
        ?string $error_description = null
    ): string {

        return self::getResourceWwwAuthenticate(
            $request,
            self::ROUTE_OAUTH_PROTECTED_RESOURCE_MCP,
            $scopes,
            $error,
            $error_description
        );
    }

    /**
     * Build the WWW-Authenticate header value for the API.
     *
     * @param ServerRequestInterface $request
     * @param array<string>          $scopes
     * @param string|null            $error
     * @param string|null            $error_description
     *
     * @return string
     */
    public static function getApiWwwAuthenticate(
        ServerRequestInterface $request,
        array $scopes = [],
        ?string $error = null,
        ?string $error_description = null
    ): string {
        return self::getResourceWwwAuthenticate(
            $request,
            self::ROUTE_OAUTH_PROTECTED_RESOURCE_API,
            $scopes,
            $error,
            $error_description
        );
    }

    /**
     * Build the WWW-Authenticate header value for a resource.
     *
     * @return string
     * @param ServerRequestInterface $request
     * @param string                 $metadata_route
     * @param array<string>          $scopes
     * @param string|null            $error
     * @param string|null            $error_description
     *
     * @return string
     */
    private static function getResourceWwwAuthenticate(
        ServerRequestInterface $request,
        string $metadata_route,
        array $scopes,
        ?string $error,
        ?string $error_description
    ): string {
        $parts = [sprintf('resource_metadata="%s"', self::getSecureWebtreesUrl($request) . $metadata_route)];

        if ($error !== null) {
            $parts[] = sprintf('error="%s"', $error);
        }

        if ($error_description !== null && $error_description !== '') {
            $parts[] = sprintf('error_description="%s"', str_replace(["\r", "\n", '"'], [' ', ' ', "'"], $error_description));
        }

        if ($scopes !== []) {
            $parts[] = sprintf('scope="%s"', implode(' ', $scopes));
        }

        return 'Bearer ' . implode(', ', $parts);
    }

    /**
     * Get a "HTTPS is required" error in RFC 6749 §5.2 JSON format.
     *
     * @return array
     */
    public static function getHttpsRequiredError(): array
    {
        return [
            'error'             => 'invalid_request',
            'error_description' => 'HTTPS is required.'
        ];
    }
}
