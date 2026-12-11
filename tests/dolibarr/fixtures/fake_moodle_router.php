<?php
/**
 * Faux serveur REST Moodle pour MoodleApiTest (serveur intégré de PHP).
 * Le comportement dépend de wsfunction ; la requête reçue est renvoyée
 * pour vérifier ce que le client envoie.
 */
if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/webservice/rest/server.php') {
    http_response_code(404);
    exit;
}

header('Content-Type: application/json');

switch ($_POST['wsfunction'] ?? '') {
    case 'test_http_error':
        http_response_code(500);
        echo '{}';
        break;
    case 'test_not_json':
        header('Content-Type: text/html');
        echo '<html>Maintenance</html>';
        break;
    case 'test_moodle_exception':
        echo json_encode(['exception' => 'webservice_access_exception', 'errorcode' => 'accessexception', 'message' => 'Access control exception']);
        break;
    default:
        echo json_encode(['method' => $_SERVER['REQUEST_METHOD'], 'received' => $_POST]);
}
