<?php
/**
 * Construction des requêtes relayées par lheo_proxy.php pour l'éditeur
 * LHEO embarqué. Classe pure (pas d'accès réseau) pour être testable.
 */
class LheoProxy
{
    public const ERR_UNKNOWN_ROUTE = 'unknown_route';
    public const ERR_NO_KEY = 'no_key';

    /** Route => [URL amont, paramètres acceptés (null = noms simples quelconques), clé requise]. */
    public const ROUTES = [
        '/proxy/koumoul/' => [
            'https://opendata.koumoul.com/data-fair/api/v1/datasets/competences-rncp/lines', null, false,
        ],
        '/proxy/koumoul-rs/' => [
            'https://opendata.koumoul.com/data-fair/api/v1/datasets/competences-rs/lines', null, false,
        ],
        '/proxy/apprentissage/' => [
            'https://api.apprentissage.beta.gouv.fr/api/certification/v1', ['identifiant.rncp'], true,
        ],
    ];

    /**
     * Découpe une chaîne de requête brute sans la transformation de PHP
     * (qui changerait "identifiant.rncp" en "identifiant_rncp").
     *
     * @return array<int, array{0:string,1:string}>
     */
    public static function parseQuery(string $query): array
    {
        $out = [];
        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }
            $kv = explode('=', $pair, 2);
            $out[] = [rawurldecode(str_replace('+', ' ', $kv[0])), rawurldecode(str_replace('+', ' ', $kv[1] ?? ''))];
        }
        return $out;
    }

    /**
     * @param string $route  PATH_INFO reçu, par exemple "/proxy/koumoul/"
     * @param string $query  chaîne de requête brute
     * @param string $apiKey clé de l'API apprentissage (vide si non configurée)
     * @return array{url:string,headers:string[]}|string tableau, ou une constante ERR_*
     */
    public static function buildUrl(string $route, string $query, string $apiKey)
    {
        if ($route !== '' && substr($route, -1) !== '/') {
            $route .= '/';
        }
        if (!isset(self::ROUTES[$route])) {
            return self::ERR_UNKNOWN_ROUTE;
        }
        [$base, $allowed, $needsKey] = self::ROUTES[$route];
        if ($needsKey && trim($apiKey) === '') {
            return self::ERR_NO_KEY;
        }
        $params = [];
        foreach (self::parseQuery($query) as [$name, $value]) {
            if ($allowed === null ? !preg_match('/^[A-Za-z0-9_.]{1,32}$/', $name) : !in_array($name, $allowed, true)) {
                continue;
            }
            $params[] = rawurlencode($name) . '=' . rawurlencode($value);
        }
        $headers = ['Accept: application/json'];
        if ($needsKey) {
            $headers[] = 'Authorization: Bearer ' . preg_replace('/[\r\n]/', '', trim($apiKey));
        }
        return ['url' => $base . ($params ? '?' . implode('&', $params) : ''), 'headers' => $headers];
    }
}
