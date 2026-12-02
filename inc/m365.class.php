<?php

/**
 * Synchronisation des licences Microsoft 365 (Microsoft Graph, lecture seule).
 *
 * Pour chaque produit (SKU) payant du tenant :
 *  - crée ou met à jour la licence GLPI correspondante (nombre de postes, date d'échéance) ;
 *  - optionnellement, aligne les utilisateurs GLPI affectés sur les attributions Microsoft 365.
 *
 * Droits d'application Microsoft Graph requis (consentement administrateur) :
 *  - LicenseAssignment.Read.All : GET /subscribedSkus
 *  - Organization.Read.All      : GET /directory/subscriptions
 *  - User.Read.All              : GET /users (uniquement si la synchronisation des utilisateurs est active)
 */
class PluginLicenseexpiryM365 extends CommonGLPI
{
    public const GRAPH_URL = 'https://graph.microsoft.com/v1.0';
    public const LOG_FILE  = 'licenseexpiry-m365';

    /** Statuts d'abonnement considérés comme actifs (Warning = période de grâce après échéance). */
    private const ACTIVE_STATUSES = ['Enabled', 'Warning'];

    /** Produits gratuits ou "viraux" ignorés par défaut (sans date d'échéance utile). */
    private const FREE_SKUS = [
        'FLOW_FREE', 'POWER_BI_STANDARD', 'POWERAPPS_VIRAL', 'POWERAPPS_DEV', 'TEAMS_EXPLORATORY',
        'CCIBOTS_PRIVPREV_VIRAL', 'STREAM', 'WINDOWS_STORE', 'MICROSOFT_BUSINESS_CENTER',
        'RIGHTSMANAGEMENT_ADHOC', 'POWERAUTOMATE_ATTENDED_RPA_VIRAL', 'FORMS_PRO', 'Microsoft_Teams_Rooms_Basic',
        'MCOPSTNC', 'POWER_BI_INDIVIDUAL_USER', 'DYN365_ENTERPRISE_VIRAL_TRIAL', 'MCOCAP',
    ];

    /** Noms commerciaux des SKU les plus courants (utilisés à la création de la licence). */
    private const SKU_NAMES = [
        'O365_BUSINESS_ESSENTIALS'  => 'Microsoft 365 Business Basic',
        'O365_BUSINESS_PREMIUM'     => 'Microsoft 365 Business Standard',
        'SPB'                       => 'Microsoft 365 Business Premium',
        'O365_BUSINESS'             => 'Microsoft 365 Apps for business',
        'OFFICESUBSCRIPTION'        => 'Microsoft 365 Apps for enterprise',
        'EXCHANGESTANDARD'          => 'Exchange Online (Plan 1)',
        'EXCHANGEENTERPRISE'        => 'Exchange Online (Plan 2)',
        'EXCHANGEDESKLESS'          => 'Exchange Online Kiosk',
        'EXCHANGEARCHIVE_ADDON'     => 'Exchange Online Archiving',
        'STANDARDPACK'              => 'Office 365 E1',
        'ENTERPRISEPACK'            => 'Office 365 E3',
        'ENTERPRISEPREMIUM'         => 'Office 365 E5',
        'SPE_E3'                    => 'Microsoft 365 E3',
        'SPE_E5'                    => 'Microsoft 365 E5',
        'SPE_F1'                    => 'Microsoft 365 F3',
        'DESKLESSPACK'              => 'Office 365 F3',
        'M365_F1'                   => 'Microsoft 365 F1',
        'VISIOCLIENT'               => 'Visio Plan 2',
        'VISIOONLINE_PLAN1'         => 'Visio Plan 1',
        'PROJECTPROFESSIONAL'       => 'Project Plan 3',
        'PROJECTPREMIUM'            => 'Project Plan 5',
        'PROJECT_P1'                => 'Project Plan 1',
        'POWER_BI_PRO'              => 'Power BI Pro',
        'PBI_PREMIUM_PER_USER'      => 'Power BI Premium Per User',
        'AAD_PREMIUM'               => 'Microsoft Entra ID P1',
        'AAD_PREMIUM_P2'            => 'Microsoft Entra ID P2',
        'EMS'                       => 'Enterprise Mobility + Security E3',
        'EMSPREMIUM'                => 'Enterprise Mobility + Security E5',
        'INTUNE_A'                  => 'Microsoft Intune Plan 1',
        'ATP_ENTERPRISE'            => 'Microsoft Defender for Office 365 (Plan 1)',
        'MDE_SMB'                   => 'Microsoft Defender for Business',
        'MCOMEETADV'                => 'Microsoft 365 Audio Conferencing',
        'MCOEV'                     => 'Microsoft Teams Phone Standard',
        'MCOPSTN1'                  => 'Microsoft Teams Domestic Calling Plan',
        'Microsoft_Teams_Premium'   => 'Microsoft Teams Premium',
        'Microsoft_Teams_Rooms_Pro' => 'Microsoft Teams Rooms Pro',
        'TEAMS_ESSENTIALS_AAD'      => 'Microsoft Teams Essentials',
        'O365_w/o_Teams_Bundle_M3'  => 'Microsoft 365 E3 (no Teams)',
        'Microsoft_365_Copilot'     => 'Microsoft 365 Copilot',
        'POWERAPPS_PER_USER'        => 'Power Apps Premium',
        'FLOW_PER_USER'             => 'Power Automate per user',
        'WIN10_VDA_E3'              => 'Windows 10/11 Enterprise E3',
        'WIN_DEF_ATP'               => 'Microsoft Defender for Endpoint P2',
        'SHAREPOINTSTORAGE'         => 'Office 365 Extra File Storage',
    ];

    private ?string $token = null;

    /** @var array<string, mixed> */
    private array $config;

    /** @var array<string, mixed> */
    private array $report = [
        'created'        => [],
        'updated'        => [],
        'unchanged'      => [],
        'skipped'        => [],
        'users_added'    => 0,
        'users_removed'  => 0,
        'users_unmatched' => [],
        'errors'         => [],
        'warnings'       => [],
    ];

    public function __construct(?array $config = null)
    {
        $this->config = $config ?? PluginLicenseexpiryConfig::getConfig();
    }

    public static function getTypeName($nb = 0)
    {
        return __('Microsoft 365 synchronization', 'licenseexpiry');
    }

    // ------------------------------------------------------------------
    // Tâche automatique
    // ------------------------------------------------------------------

    public static function cronInfo($name)
    {
        if ($name === 'm365sync') {
            return ['description' => __('Microsoft 365 licenses synchronization', 'licenseexpiry')];
        }
        return [];
    }

    public static function cronM365sync(CronTask $task)
    {
        $sync = new self();
        if (!$sync->isConfigured()) {
            $task->log(__('Microsoft 365 synchronization is not configured', 'licenseexpiry'));
            return 0;
        }
        $report = $sync->run();
        $task->addVolume(count($report['created']) + count($report['updated']));
        foreach (self::formatReport($report) as $line) {
            $task->log($line);
        }
        return (count($report['errors']) || count($report['warnings'])) ? -1 : 1;
    }

    // ------------------------------------------------------------------
    // Point d'entrée
    // ------------------------------------------------------------------

    public function isConfigured(): bool
    {
        return !empty($this->config['m365_enabled'])
            && !empty($this->config['m365_tenant_id'])
            && !empty($this->config['m365_client_id'])
            && !empty($this->config['m365_client_secret']);
    }

    /**
     * Vérifie l'accès à Microsoft Graph sans rien modifier dans GLPI.
     *
     * @return array{ok: bool, message: string}
     */
    public function testConnection(): array
    {
        try {
            $skus = $this->graphGetAll('/subscribedSkus');
            $subs = $this->graphGetAll('/directory/subscriptions');
            $msg = sprintf(
                __('Connection OK: %1$d products, %2$d subscriptions', 'licenseexpiry'),
                count($skus),
                count($subs)
            );
            if (!empty($this->config['m365_sync_users'])) {
                $this->graphGet('/users?$select=id&$top=1');
                $msg .= ' — ' . __('user read access OK', 'licenseexpiry');
            }
            return ['ok' => true, 'message' => $msg];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Lance la synchronisation.
     *
     * @param bool $dry_run Simulation : tout est calculé puis annulé (transaction).
     * @return array<string, mixed> Rapport
     */
    public function run(bool $dry_run = false): array
    {
        global $DB;

        try {
            $skus = $this->graphGetAll('/subscribedSkus');
            $subs = $this->graphGetAll('/directory/subscriptions');
            $m365_users = !empty($this->config['m365_sync_users'])
                ? $this->graphGetAll('/users?$select=id,userPrincipalName,mail,accountEnabled,assignedLicenses&$top=999')
                : null;
        } catch (Throwable $e) {
            $this->report['errors'][] = $e->getMessage();
            $this->saveResult($dry_run);
            return $this->report;
        }

        $DB->beginTransaction();
        try {
            $licenses = $this->syncLicenses($skus, $subs);
            if ($m365_users !== null) {
                $this->syncUsers($licenses, $m365_users);
            }
        } catch (Throwable $e) {
            $this->report['errors'][] = $e->getMessage();
        }

        $expiry = self::getSecretExpiry($this->config);
        if ($expiry !== null && $expiry['level'] !== 'valid') {
            $this->report['warnings'][] = $expiry['label'];
        }

        if ($dry_run || count($this->report['errors'])) {
            $DB->rollBack();
        } else {
            $DB->commit();
        }

        $this->saveResult($dry_run);
        return $this->report;
    }

    /**
     * État du secret client Microsoft d'après sa date d'expiration saisie.
     *
     * @return array{date: string, days: int, level: string, label: string}|null null si aucune date
     */
    public static function getSecretExpiry(array $config): ?array
    {
        $date = (string) ($config['m365_secret_expire'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date === '0000-00-00') {
            return null;
        }
        $days = (int) floor((strtotime($date) - strtotime(date('Y-m-d'))) / DAY_TIMESTAMP);
        if ($days < 0) {
            $level = 'expired';
            $label = sprintf(__('The Microsoft 365 client secret expired on %s: renew it in Entra ID', 'licenseexpiry'), Html::convDate($date));
        } else {
            $level = $days <= (int) ($config['alert_days_orange'] ?? 30) ? 'warning' : 'valid';
            $label = sprintf(__('The Microsoft 365 client secret expires on %1$s (in %2$d days)', 'licenseexpiry'), Html::convDate($date), $days);
        }
        return ['date' => $date, 'days' => $days, 'level' => $level, 'label' => $label];
    }

    // ------------------------------------------------------------------
    // Licences
    // ------------------------------------------------------------------

    /**
     * @return array<string, int> skuId (minuscule) => id de la licence GLPI
     */
    private function syncLicenses(array $skus, array $subs): array
    {
        $by_sku = [];
        foreach ($subs as $sub) {
            $by_sku[strtolower((string) ($sub['skuId'] ?? ''))][] = $sub;
        }

        $excluded = array_map('strtoupper', array_filter(array_map(
            'trim',
            explode(',', (string) ($this->config['m365_excluded_skus'] ?? ''))
        )));
        $free = array_map('strtoupper', self::FREE_SKUS);

        $result = [];
        foreach ($skus as $sku) {
            $sku_id   = strtolower((string) $sku['skuId']);
            $part     = (string) ($sku['skuPartNumber'] ?? $sku_id);
            $name     = self::SKU_NAMES[$part] ?? $part;

            if (in_array(strtoupper($part), $excluded, true) || in_array(strtoupper($part), $free, true)) {
                $this->report['skipped'][] = sprintf('%s (%s)', $name, __('excluded', 'licenseexpiry'));
                continue;
            }

            $sku_subs = array_filter(
                $by_sku[$sku_id] ?? [],
                fn($s) => ($s['status'] ?? '') !== 'Deleted'
                    && !(!empty($this->config['m365_ignore_trials']) && !empty($s['isTrial']))
            );
            if (!count($sku_subs)) {
                $this->report['skipped'][] = sprintf('%s (%s)', $name, __('no paid subscription', 'licenseexpiry'));
                continue;
            }

            $active = array_filter($sku_subs, fn($s) => in_array($s['status'] ?? '', self::ACTIVE_STATUSES, true));
            $number = array_sum(array_map(fn($s) => (int) ($s['totalLicenses'] ?? 0), $active));

            // Échéance : prochaine date de changement d'état des abonnements actifs
            $dates = [];
            foreach ($active as $s) {
                if (!empty($s['nextLifecycleDateTime'])) {
                    $dates[] = (new DateTime($s['nextLifecycleDateTime']))
                        ->setTimezone(new DateTimeZone(date_default_timezone_get()))
                        ->format('Y-m-d');
                }
            }
            $enabled = array_filter($sku_subs, fn($s) => ($s['status'] ?? '') === 'Enabled');
            if (!count($enabled)) {
                // Plus aucun abonnement en état normal : licence échue (grâce, suspendue ou bloquée)
                $expire = date('Y-m-d', strtotime('-1 day'));
            } elseif (count($dates)) {
                $expire = min($dates);
            } else {
                $this->report['skipped'][] = sprintf('%s (%s)', $name, __('no expiry date', 'licenseexpiry'));
                continue;
            }

            $statuses = array_count_values(array_map(fn($s) => $s['status'] ?? '?', $sku_subs));
            $license_id = $this->upsertLicense($sku_id, $part, $name, $number, $expire, $statuses);
            if ($license_id) {
                $result[$sku_id] = $license_id;
            }
        }
        return $result;
    }

    private function upsertLicense(string $sku_id, string $part, string $name, int $number, string $expire, array $statuses): ?int
    {
        global $DB;

        $license = new SoftwareLicense();
        $license_id = $this->getLinkedLicenseId($sku_id);

        // Première synchronisation : rapprochement par nom avec une licence existante
        if (!$license_id) {
            $row = $DB->request([
                'SELECT' => ['id'],
                'FROM'   => 'glpi_softwarelicenses',
                'WHERE'  => ['name' => $name, 'is_deleted' => 0],
                'LIMIT'  => 1,
            ])->current();
            $license_id = $row ? (int) $row['id'] : null;
        }

        $label = sprintf('%s : %d, %s', $name, $number, Html::convDate($expire));
        if (array_keys($statuses) !== ['Enabled']) {
            $label .= ' [' . implode(', ', array_map(fn($k, $v) => "{$k}×{$v}", array_keys($statuses), $statuses)) . ']';
        }

        if ($license_id && $license->getFromDB($license_id)) {
            $changes = [];
            if ((int) $license->fields['number'] !== $number) {
                $changes['number'] = $number;
            }
            if ((string) $license->fields['expire'] !== $expire) {
                $changes['expire'] = $expire;
            }
            if ($changes) {
                $license->update(['id' => $license_id] + $changes);
                $this->report['updated'][] = $label;
            } else {
                $this->report['unchanged'][] = $label;
            }
        } else {
            $license_id = (int) $license->add([
                'name'                    => $name,
                'softwares_id'            => $this->getSoftwareId($name),
                'entities_id'             => (int) ($this->config['m365_entities_id'] ?? 0),
                'is_recursive'            => 1,
                'number'                  => $number,
                'expire'                  => $expire,
                'softwarelicensetypes_id' => $this->getSubscriptionTypeId(),
                'comment'                 => sprintf(__('Created by Microsoft 365 synchronization (SKU %s)', 'licenseexpiry'), $part),
            ]);
            if (!$license_id) {
                $this->report['errors'][] = sprintf(__('Unable to create license %s', 'licenseexpiry'), $name);
                return null;
            }
            $this->report['created'][] = $label;
        }

        $this->linkLicense($sku_id, $part, $license_id);
        return $license_id;
    }

    private function getLinkedLicenseId(string $sku_id): ?int
    {
        global $DB;
        $row = $DB->request([
            'SELECT'     => ['l.softwarelicenses_id'],
            'FROM'       => 'glpi_plugin_licenseexpiry_m365skus AS l',
            'INNER JOIN' => [
                'glpi_softwarelicenses AS s' => ['FKEY' => ['l' => 'softwarelicenses_id', 's' => 'id']],
            ],
            'WHERE'      => ['l.sku_id' => $sku_id, 's.is_deleted' => 0],
        ])->current();
        return $row ? (int) $row['softwarelicenses_id'] : null;
    }

    private function linkLicense(string $sku_id, string $part, int $license_id): void
    {
        global $DB;
        $DB->updateOrInsert(
            'glpi_plugin_licenseexpiry_m365skus',
            [
                'sku_part_number'     => $part,
                'softwarelicenses_id' => $license_id,
                'date_mod'            => date('Y-m-d H:i:s'),
            ],
            ['sku_id' => $sku_id]
        );
    }

    private function getSoftwareId(string $name): int
    {
        global $DB;
        $entity = (int) ($this->config['m365_entities_id'] ?? 0);
        $row = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => 'glpi_softwares',
            'WHERE'  => ['name' => $name, 'is_deleted' => 0, 'is_template' => 0],
            'LIMIT'  => 1,
        ])->current();
        if ($row) {
            return (int) $row['id'];
        }
        $manufacturer = new Manufacturer();
        $manufacturers_id = $manufacturer->getFromDBByCrit(['name' => 'Microsoft'])
            ? $manufacturer->getID()
            : (int) $manufacturer->add(['name' => 'Microsoft']);
        $software = new Software();
        return (int) $software->add([
            'name'             => $name,
            'entities_id'      => $entity,
            'is_recursive'     => 1,
            'manufacturers_id' => $manufacturers_id,
        ]);
    }

    private function getSubscriptionTypeId(): int
    {
        $type = new SoftwareLicenseType();
        foreach (['Abonnement', 'Subscription'] as $name) {
            if ($type->getFromDBByCrit(['name' => $name])) {
                return $type->getID();
            }
        }
        return 0;
    }

    // ------------------------------------------------------------------
    // Utilisateurs
    // ------------------------------------------------------------------

    /**
     * @param array<string, int> $licenses skuId => licence GLPI
     */
    private function syncUsers(array $licenses, array $m365_users): void
    {
        global $DB;

        if (!count($licenses)) {
            return;
        }
        // Garde-fou : une liste vide retirerait toutes les affectations
        if (!count($m365_users)) {
            $this->report['warnings'][] = __('Microsoft 365 returned no user: user assignments left unchanged', 'licenseexpiry');
            return;
        }

        // Index des utilisateurs GLPI : email et identifiant de connexion
        $glpi_by_key = [];
        foreach ($DB->request(['SELECT' => ['users_id', 'email'], 'FROM' => 'glpi_useremails']) as $row) {
            $glpi_by_key[strtolower($row['email'])] = (int) $row['users_id'];
        }
        // Par identifiant de connexion : uniquement les comptes issus d'un annuaire (pas les comptes locaux GLPI)
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name'],
                'FROM'   => 'glpi_users',
                'WHERE'  => ['is_deleted' => 0, 'NOT' => ['authtype' => Auth::DB_GLPI]],
            ]) as $row
        ) {
            $glpi_by_key[strtolower($row['name'])] ??= (int) $row['id'];
        }

        // Attributions souhaitées : licence GLPI => [users_id]
        $wanted = array_fill_keys(array_values($licenses), []);
        foreach ($m365_users as $u) {
            $sku_ids = array_map(fn($l) => strtolower((string) ($l['skuId'] ?? '')), $u['assignedLicenses'] ?? []);
            $sku_ids = array_values(array_intersect($sku_ids, array_keys($licenses)));
            if (!count($sku_ids)) {
                continue;
            }
            $upn = strtolower((string) ($u['userPrincipalName'] ?? ''));
            $users_id = $glpi_by_key[strtolower((string) ($u['mail'] ?? ''))]
                ?? $glpi_by_key[$upn]
                ?? $glpi_by_key[strstr($upn, '@', true) ?: $upn]
                ?? null;
            if (!$users_id) {
                $this->report['users_unmatched'][] = $u['userPrincipalName'] ?? $u['id'];
                continue;
            }
            foreach ($sku_ids as $sku_id) {
                $wanted[$licenses[$sku_id]][$users_id] = true;
            }
        }

        $link = new SoftwareLicense_User();
        foreach ($wanted as $license_id => $users) {
            $current = [];
            foreach (
                $DB->request([
                    'SELECT' => ['id', 'users_id'],
                    'FROM'   => 'glpi_softwarelicenses_users',
                    'WHERE'  => ['softwarelicenses_id' => $license_id],
                ]) as $row
            ) {
                $current[(int) $row['users_id']] = (int) $row['id'];
            }
            // Retraits d'abord (libère le quota), puis ajouts
            foreach (array_diff_key($current, $users) as $id) {
                if ($link->delete(['id' => $id], true)) {
                    $this->report['users_removed']++;
                }
            }
            foreach (array_keys(array_diff_key($users, $current)) as $users_id) {
                if ($link->add(['softwarelicenses_id' => $license_id, 'users_id' => $users_id])) {
                    $this->report['users_added']++;
                } else {
                    $this->report['warnings'][] = sprintf(
                        __('Unable to assign license %1$d to user %2$d (quota reached?)', 'licenseexpiry'),
                        $license_id,
                        $users_id
                    );
                }
            }
        }
    }

    // ------------------------------------------------------------------
    // Microsoft Graph
    // ------------------------------------------------------------------

    private function getToken(): string
    {
        if ($this->token !== null) {
            return $this->token;
        }
        $secret = (new GLPIKey())->decrypt($this->config['m365_client_secret'] ?? '');
        $url = sprintf(
            'https://login.microsoftonline.com/%s/oauth2/v2.0/token',
            rawurlencode((string) $this->config['m365_tenant_id'])
        );
        $data = $this->httpRequest('POST', $url, [
            'body' => [
                'grant_type'    => 'client_credentials',
                'client_id'     => (string) $this->config['m365_client_id'],
                'client_secret' => (string) $secret,
                'scope'         => 'https://graph.microsoft.com/.default',
            ],
        ]);
        if (empty($data['access_token'])) {
            throw new RuntimeException(__('Microsoft did not return an access token', 'licenseexpiry'));
        }
        return $this->token = $data['access_token'];
    }

    /**
     * GET Graph d'une ressource (une page).
     */
    protected function graphGet(string $path_or_url): array
    {
        $url = str_starts_with($path_or_url, 'https://') ? $path_or_url : self::GRAPH_URL . $path_or_url;
        if (!str_starts_with($url, self::GRAPH_URL . '/')) {
            throw new RuntimeException('Unexpected Graph URL: ' . $url);
        }
        return $this->httpRequest('GET', $url, [
            'headers' => ['Authorization' => 'Bearer ' . $this->getToken()],
        ]);
    }

    /**
     * GET Graph d'une collection, toutes pages (@odata.nextLink).
     */
    protected function graphGetAll(string $path): array
    {
        $items = [];
        $next = $path;
        $guard = 0;
        while ($next && $guard++ < 100) {
            $data  = $this->graphGet($next);
            $items = array_merge($items, $data['value'] ?? []);
            $next  = $data['@odata.nextLink'] ?? null;
        }
        return $items;
    }

    private function httpRequest(string $method, string $url, array $options): array
    {
        $client = new \Glpi\Toolbox\HttpClient(self::class, [
            'timeout'       => 30,
            // Le secret et le jeton ne doivent jamais suivre une redirection vers un autre hôte
            'max_redirects' => 0,
        ]);
        try {
            $response = $client->request($method, $url, $options);
            return $response->toArray();
        } catch (\Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface $e) {
            $body = json_decode($e->getResponse()->getContent(false), true) ?: [];
            $detail = $body['error_description'] ?? $body['error']['message'] ?? $body['error'] ?? '';
            if (is_array($detail)) {
                $detail = json_encode($detail);
            }
            // Message d'erreur Entra ID : première ligne seulement (sans trace ni identifiants de corrélation)
            $detail = strtok((string) $detail, "\r\n");
            $detail = trim((string) preg_replace('/\s*Trace ID:.*$/s', '', (string) $detail));
            throw new RuntimeException(sprintf(
                'Microsoft %d : %s',
                $e->getResponse()->getStatusCode(),
                $detail ?: __('unknown error', 'licenseexpiry')
            ));
        }
    }

    // ------------------------------------------------------------------
    // Rapport
    // ------------------------------------------------------------------

    private function saveResult(bool $dry_run): void
    {
        global $DB;

        $lines = self::formatReport($this->report);
        Toolbox::logInFile(self::LOG_FILE, ($dry_run ? '[SIMULATION] ' : '') . implode(' | ', $lines) . "\n");
        if ($dry_run) {
            return;
        }
        $DB->update('glpi_plugin_licenseexpiry_configs', [
            'm365_last_sync'   => date('Y-m-d H:i:s'),
            'm365_last_result' => json_encode($this->report, JSON_UNESCAPED_UNICODE),
        ], ['id' => 1]);
    }

    /**
     * @return string[]
     */
    public static function formatReport(array $r): array
    {
        $lines = [];
        foreach (['errors' => __('Errors', 'licenseexpiry'), 'warnings' => __('Warnings', 'licenseexpiry'), 'created' => __('Created', 'licenseexpiry'), 'updated' => __('Updated', 'licenseexpiry'), 'unchanged' => __('Unchanged', 'licenseexpiry'), 'skipped' => __('Ignored', 'licenseexpiry')] as $key => $label) {
            if (!empty($r[$key])) {
                $lines[] = sprintf('%s (%d) : %s', $label, count($r[$key]), implode(' ; ', $r[$key]));
            }
        }
        if (($r['users_added'] ?? 0) || ($r['users_removed'] ?? 0) || !empty($r['users_unmatched'])) {
            $line = sprintf(
                __('Users: %1$d added, %2$d removed', 'licenseexpiry'),
                $r['users_added'] ?? 0,
                $r['users_removed'] ?? 0
            );
            if (!empty($r['users_unmatched'])) {
                $line .= sprintf(
                    ' — ' . __('%1$d not found in GLPI: %2$s', 'licenseexpiry'),
                    count($r['users_unmatched']),
                    implode(', ', array_slice($r['users_unmatched'], 0, 15)) . (count($r['users_unmatched']) > 15 ? '…' : '')
                );
            }
            $lines[] = $line;
        }
        return $lines ?: [__('Nothing to do', 'licenseexpiry')];
    }
}
