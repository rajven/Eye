<?php
if (!defined("CONFIG")) {
    die("Not defined");
}

require_once($_SERVER['DOCUMENT_ROOT'] . "/inc/consts.php");
require_once($_SERVER['DOCUMENT_ROOT'] . "/inc/snmp.php");

//ValidIpAddressRegex = "^(([0-9]|[1-9][0-9]|1[0-9]{2}|2[0-4][0-9]|25[0-5])\.){3}([0-9]|[1-9][0-9]|1[0-9]{2}|2[0-4][0-9]|25[0-5])$";
//ValidHostnameRegex = "^(([a-zA-Z0-9]|[a-zA-Z0-9][a-zA-Z0-9\-]*[a-zA-Z0-9])\.)*([A-Za-z0-9]|[A-Za-z0-9][A-Za-z0-9\-]*[A-Za-z0-9])$";
//$ValidMacAddressRegex="^([0-9A-Fa-f]{2}[:-]){5}[0-9A-Fa-f]{2}|([0-9a-fA-F]{4}[\\.-][0-9a-fA-F]{4}[\\.-][0-9a-fA-F]{4})|[0-9A-Fa-f]{12}$";


$config["init"] = 0;

// #### vendor id
// 1, Unknown
// 2, 'Eltex'
// 3, 'Huawei'
// 4, 'Zyxel'
// 5, 'Raisecom'
// 6, 'SNR'
// 7, 'Dlink'
// 8, 'Allied Telesis'
// 9, 'Mikrotik'
// 10, 'NetGear'
// 11, 'Ubiquiti'
// 15, 'HP'
// 16, 'Cisco'
// 17, 'Maipu'
// 18, 'Asus'

// Функция для безопасного получения параметров
/*
FILTER_DEFAULT              // Без фильтрации (по умолчанию)
FILTER_UNSAFE_RAW           // Без фильтрации (аналогично FILTER_DEFAULT)
FILTER_CALLBACK             // Пользовательская функция обратного вызова

FILTER_VALIDATE_BOOLEAN    // true/false/1/0/"1"/"0"/"yes"/"no"
FILTER_VALIDATE_EMAIL      // Email адрес
FILTER_VALIDATE_FLOAT      // Число с плавающей точкой
FILTER_VALIDATE_INT        // Целое число
FILTER_VALIDATE_IP         // IP адрес (IPv4/IPv6)
FILTER_VALIDATE_REGEXP     // По регулярному выражению
FILTER_VALIDATE_URL        // URL адрес
FILTER_VALIDATE_DOMAIN     // Доменное имя (PHP 7.0+)

FILTER_SANITIZE_EMAIL          // Удаляет все кроме букв, цифр и !#$%&'*+-/=?^_`{|}~@.[]
FILTER_SANITIZE_ENCODED        // URL-encode строка
FILTER_SANITIZE_MAGIC_QUOTES   // Apply addslashes()
FILTER_SANITIZE_NUMBER_FLOAT   // Удаляет все кроме цифр, +- и .,eE
FILTER_SANITIZE_NUMBER_INT     // Удаляет все кроме цифр и +-
FILTER_SANITIZE_SPECIAL_CHARS  // HTML-escape '"<>& и символы с ASCII < 32
FILTER_SANITIZE_FULL_SPECIAL_CHARS // Эквивалентно htmlspecialchars()
FILTER_SANITIZE_STRING         // Устарело - используйте FILTER_SANITIZE_FULL_SPECIAL_CHARS
FILTER_SANITIZE_STRIPPED       // Устарело
FILTER_SANITIZE_URL            // Удаляет все кроме букв, цифр и $-_.+!*'(),{}|\\^~[]`<>#%";/?:@&=

Flags::

// Для FILTER_VALIDATE_BOOLEAN
FILTER_NULL_ON_FAILURE      // Возвращает null вместо false при failure

// Для FILTER_VALIDATE_INT
FILTER_FLAG_ALLOW_OCTAL     // Разрешает восьмеричные числа (0123)
FILTER_FLAG_ALLOW_HEX       // Разрешает шестнадцатеричные числа (0x1A)

// Для FILTER_VALIDATE_FLOAT
FILTER_FLAG_ALLOW_THOUSAND  // Разрешает разделитель тысяч (1,234.56)
FILTER_FLAG_ALLOW_SCIENTIFIC// Разрешает научную нотацию (1.2e3)

// Для FILTER_VALIDATE_IP
FILTER_FLAG_IPV4            // Только IPv4
FILTER_FLAG_IPV6            // Только IPv6
FILTER_FLAG_NO_PRIV_RANGE   // Запрещает частные IP (10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16)
FILTER_FLAG_NO_RES_RANGE    // Запрещает зарезервированные IP
FILTER_FLAG_GLOBAL_RANGE    // Разрешает только глобальные IP

// Для FILTER_VALIDATE_URL
FILTER_FLAG_PATH_REQUIRED   // Требует наличие path (/page.html)
FILTER_FLAG_QUERY_REQUIRED  // Требует наличие query string (?id=1)

// Для FILTER_SANITIZE_STRING
FILTER_FLAG_NO_ENCODE_QUOTES // Не кодировать кавычки
FILTER_FLAG_STRIP_LOW        // Удаляет символы с ASCII < 32
FILTER_FLAG_STRIP_HIGH       // Удаляет символы с ASCII > 127
FILTER_FLAG_ENCODE_LOW       // Кодирует символы с ASCII < 32
FILTER_FLAG_ENCODE_HIGH      // Кодирует символы с ASCII > 127
FILTER_FLAG_ENCODE_AMP       // Кодирует амперсанд (&)
*/

function needs_decoding($str) {
    // Проверяем, есть ли хотя бы один %-код, и корректен ли он
    return preg_match('/%[0-9A-Fa-f]{2}/', $str);
}

/**
 * Получает параметр только из POST (скаляр или массив)
 */
function getPOST($name, $page_url = null, $default = null, $filter = FILTER_DEFAULT, $options = []) {
    // Обработка массивов
    if (isset($_POST[$name]) && is_array($_POST[$name])) {
        return $_POST[$name];
    }

    // Проверяем, был ли параметр вообще передан
    if (!isset($_POST[$name])) {
        // Не передан — пробуем сессию
        if ($page_url !== null && isset($_SESSION[$page_url][$name])) {
            return $_SESSION[$page_url][$name];
        }
        return $default;
    }

    // Передан как пустая строка — сразу default
    if ($_POST[$name] === '') {
        return $default;
    }

    // Обычная фильтрация
    $value = filter_input(INPUT_POST, $name, $filter, $options);
    if ($value === false || $value === null) {
        return $default;
    }

    return $value;
}

/**
 * Получает параметр из POST или GET (скаляр или массив)
 * Приоритет: POST > GET
 */
function getParam($name, $page_url = null, $default = null, $filter = FILTER_DEFAULT, $options = []) {
    // Сначала проверяем POST (массивы)
    if (isset($_POST[$name]) && is_array($_POST[$name])) {
        return $_POST[$name];
    }
    
    // Потом GET (массивы)
    if (isset($_GET[$name]) && is_array($_GET[$name])) {
        return $_GET[$name];
    }

    // Проверяем скалярные значения
    $post_exists = isset($_POST[$name]);
    $get_exists  = isset($_GET[$name]);

    // Если параметр есть в POST
    if ($post_exists) {
        if ($_POST[$name] === '') {
            return $default;
        }
        $value = filter_input(INPUT_POST, $name, $filter, $options);
        if ($value !== false && $value !== null) {
            return $value;
        }
        return $default;
    }
    
    // Если параметр есть в GET
    if ($get_exists) {
        if ($_GET[$name] === '') {
            return $default;
        }
        $value = filter_input(INPUT_GET, $name, $filter, $options);
        if ($value !== false && $value !== null) {
            return $value;
        }
        return $default;
    }

    // Параметр не передан ни в POST, ни в GET — пробуем сессию
    if ($page_url !== null && isset($_SESSION[$page_url][$name])) {
        return $_SESSION[$page_url][$name];
    }
    
    return $default;
}

function intval_or_zero($v): int {
    return is_numeric($v) ? intval($v) : 0;
}

function normalize_vlan($vlan): int {
    $v = intval_or_zero($vlan);
    return ($v >= 1 && $v <= 4096) ? $v : 1;
}

function validate_dhcp_range(int $start, int $stop, int $net_start, int $net_stop): bool {
    if (!$start || !$stop) return false;
    if ($start >= $stop) return false;
    if ($start <= $net_start) return false;
    if ($stop  >= $net_stop) return false;
    return true;
}

function get_dhcp_gateway($gw_raw, $fallback): int {
    $gw = ip2long(trim((string)$gw_raw));
    return $gw ? $gw : $fallback;
}

function safeUrlEncode($url) {
    // Сначала декодируем на случай двойного кодирования
    $decoded = urldecode($url);
    // Если после декодирования получили другой результат - значит был закодирован
    if ($decoded !== $url) {
        // Уже был закодирован - возвращаем декодированную версию
        return $url; // Или $decoded в зависимости от логики
    }
    // Не был закодирован - кодируем
    return urlencode($url);
}

function getSafeRedirectUrl(string $default = '/'): string {
    $url = filter_input(INPUT_GET, 'redirect_url', FILTER_SANITIZE_URL)
        ?? filter_input(INPUT_POST, 'redirect_url', FILTER_SANITIZE_URL)
        ?? $default;

    $default = safeUrlEncode($default);
    $decodedUrl = urldecode($url);

    // Проверяем:
    // 1. URL начинается с `/` (но не `//` или `http://`)
    // 2. Содержит только разрешённые символы (a-z, 0-9, -, _, /, ?, =, &, ., ~)
    if (!preg_match('/^\/(?!\/)[a-z0-9\-_\/?=&.~]*$/i', $decodedUrl)) {
        return $default;
    }

    // Проверяем:
    // 1. Начинается с /, не содержит //, ~, %00
    // 2. Разрешённые символы: a-z, 0-9, -, _, /, ?, =, &, .
    // 3. Допустимые форматы:
    //    - /path/          (слэш на конце)
    //    - /path           (без слэша)
    //    - /file.html      (только .html)
    //    - /script.php     (только .php)
    //    - Любой вариант с параметрами (?id=1)
    if (!preg_match(
        '/^\/'                      // Начинается с /
        . '(?!\/)'                  // Не //
        . '[a-z0-9\-_\/?=&.]*'      // Разрешённые символы
        . '(?:\/'                   // Варианты окончаний:
          . '|\.(html|php)(?:\?[a-z0-9\-_=&]*)?'  // .html/.php (+ параметры)
          . '|(?:\?[a-z0-9\-_=&]*)?' // Или параметры без расширения
        . ')$/i', 
        $decodedUrl
    )) {
        return $default;
    }

    // Дополнительная защита: явно блокируем /config/, /vendor/ и т.д.
    if (preg_match('/(^|\/)(cfg|inc|log|sessions|tmp)(\/|$)/i', $decodedUrl)) {
        return $default;
    }

    return safeUrlEncode($url);
}

function randomPassword(int $length = 8): string
{
    $alphabet = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ1234567890';
    $alphaLength = strlen($alphabet);      // 62
    $max = 256 - (256 % $alphaLength);     // 248

    $pass = '';
    while (strlen($pass) < $length) {
        $bytes = random_bytes($length * 2); // с запасом на отбраковку
        for ($i = 0, $n = strlen($bytes); $i < $n && strlen($pass) < $length; $i++) {
            $v = ord($bytes[$i]);
            if ($v < $max) {
                $pass .= $alphabet[$v % $alphaLength];
            }
        }
    }
    return $pass;
}

if (!function_exists('mb_ucfirst')) {
    function mb_ucfirst(string $string, ?string $encoding = null): string
    {
        if ($string === '') {
            return '';
        }
        $encoding ??= mb_internal_encoding();
        $firstChar = mb_substr($string, 0, 1, $encoding);
        return mb_strtoupper($firstChar, $encoding) . 
               mb_substr($string, 1, null, $encoding);
    }
}

function get_user_acl()
{
    // Получаем текущий логин
    $currentLogin = null;
    if (!empty($_SESSION['login'])) {
        $currentLogin = $_SESSION['login'];
    }
    // Получаем user_id
    $user_id = $_SESSION['user_id'] ?? null;
    // Получаем права
    $acl = $_SESSION['acl'] ?? null;

    // Приведение ACL к целому числу
    $user_level = (int)$acl;

    // Проверка аутентификации
    if (!$currentLogin || !$user_id || !$user_level) {
        return 0;
    }

    return $user_level;
}

// 1 when the reader of the page has the full access of the administrator
function acl_is_admin()
{
    return get_user_acl() === ACL_ADMIN;
}

// 1 when the reader may change the parameters of the records of eye: it is the
// administrator and the operator, and the reader with the view only is not among them
function acl_can_edit()
{
    $acl = get_user_acl();
    return $acl === ACL_ADMIN || $acl === ACL_OPERATOR;
}

// the answer of a page or of an endpoint which is asked for an action the reader has no
// right for: neither the page nor the list is drawn, the refusal is loud, and the reason
// stays in the work log - a valid token of the csrf belongs to the reader, and it is not
// the right of the action. the block of the answer is the same which the dialogs of the
// mass operations read back, so the reason appears in the dialog of the list allso
function acl_denied($db, $caption)
{
    LOG_WARNING($db, "Access: the level " . get_user_acl() . " of the reader asks for an action: $caption");
    http_response_code(403);
    header('Content-Type: text/html; charset=UTF-8');
    print '<div class="result err">' . sprintf(WEB_mass_no_rights, $caption) . '</div>';
    exit;
}

function get_datetime_display($datetime) {
    if (is_empty_datetime($datetime)) { return "-"; } else { return $datetime; }
}

function is_empty_datetime($datetime) {
    if (empty($datetime)) {
        return true;
    }
    
    // Проверяем формат даты и "нулевые" значения
    if ($datetime === '0000-00-00 00:00:00') {
        return true;
    }
    
    // Регулярное выражение для даты в формате YYYY-MM-DD HH:MM:SS
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2}):(\d{2})$/', $datetime, $matches)) {
        return false; // Неверный формат — считаем валидным
    }
    
    $year = (int)$matches[1];
    $month = (int)$matches[2];
    $day = (int)$matches[3];
    $hour = (int)$matches[4];
    $minute = (int)$matches[5];
    $second = (int)$matches[6];
    
    // Проверяем, что дата в пределах "нулевого" диапазона
    // Unix epoch начинается с 1970-01-01 00:00:00 UTC
    // Но из-за часовых поясов могут быть варианты вроде 1970-01-01 03:00:00
    if ($year == 1970 && $month == 1 && $day == 1) {
        // Допускаем небольшой диапазон часов (0-12) как "нулевую" дату
        if ($hour >= 0 && $hour <= 12 && $minute == 0 && $second == 0) {
            return true;
        }
    }
    
    // Также проверяем даты до 1970 года (иногда бывают)
    if ($year < 1970) {
        return true;
    }
    
    return false;
}

// 1 когда за соединением стоит PostgreSQL: движок спрашивается у самого соединения, а не
// из конфигурации — установщик разных версий писал имя типа по разному. Ответ помнится
// на каждое соединение: скрипт сверки схемы держит рабочую и чистую базу одновременно.
// Ключом служит само соединение, а не его номер: номер освобождённого объекта php отдаёт
// заново, и новое соединение унаследовало бы ответ старого
function db_is_pgsql($db)
{
    static $answers = null;
    if ($answers === null) {
        $answers = new SplObjectStorage();
    }
    if (!isset($answers[$db])) {
        $answers[$db] = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
    }
    return $answers[$db];
}

// Разница двух колонок с датой в секундах. Движки её считают разными выражениями, и
// наивное "колонка минус колонка" из mysql секундам не равно вовсе: тот движок вычитает
// даты как числа YYYYMMDDHHMMSS, а PostgreSQL не умеет ни ABS(interval), ни
// UNIX_TIMESTAMP()
function db_ts_diff($db, $left, $right)
{
    if (db_is_pgsql($db)) {
        return 'ABS(EXTRACT(EPOCH FROM (' . $left . ' - ' . $right . ')))';
    }
    return 'ABS(TIMESTAMPDIFF(SECOND, ' . $left . ', ' . $right . '))';
}

// Сколько секунд прошло от колонки с датой до момента чтения
function db_ts_passed($db, $column)
{
    if (db_is_pgsql($db)) {
        return 'EXTRACT(EPOCH FROM (LOCALTIMESTAMP - ' . $column . '))';
    }
    return 'TIMESTAMPDIFF(SECOND, ' . $column . ', NOW())';
}

// Момент «N дней назад» от текущего: выражение с одним знаком вопроса, параметр - число
// дней. DATE_SUB умеет считать его только mysql, make_interval - только PostgreSQL, при
// этом postgres берёт время без зоны, как и хранит его глаз
function db_ts_days_ago($db)
{
    if (db_is_pgsql($db)) {
        return 'LOCALTIMESTAMP - make_interval(days => ?)';
    }
    return 'DATE_SUB(NOW(), INTERVAL ? DAY)';
}

function get_user_ip()
{
    return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
}

/**
 * Преобразует строку вида "10G", "500M", "2k" в килобиты/с (целое число)
 * 
 * @param string $bitrate_str Строка с битрейтом (например: "10G", "500M", "2k")
 * @return int Количество килобит/с (целое число)
 */
function bitrate_to_kbps($bitrate_str) {
    if (!is_string($bitrate_str)) {
        return 0;
    }
    
    // Регулярное выражение: число (возможно с десятичной точкой) + необязательная единица
    if (!preg_match('/^(\d+(?:\.\d+)?)\s*([kMG])?$/i', $bitrate_str, $matches)) {
        return 0;
    }
    
    $value = (float)$matches[1];
    $unit = strtoupper($matches[2] ?? 'k');
    
    switch ($unit) {
        case 'G':
            return (int)($value * 1000000);
        case 'M':
            return (int)($value * 1000);
        case 'K':
        default:
            return (int)$value;
    }
}

/**
 * Преобразует килобиты/с в человекочитаемую строку (только целые значения)
 * 
 * @param int $kbps Количество килобит/с
 * @return string Человекочитаемая строка (например: "10G", "500M", "2k")
 */
function kbps_to_bitrate($kbps) {
    if (!is_numeric($kbps) || $kbps <= 0) {
        return "0k";
    }
    
    $kbps = (int)$kbps;
    
    if ($kbps >= 1000000) {
        return ($kbps / 1000000) . "G";
    } elseif ($kbps >= 1000) {
        return ($kbps / 1000) . "M";
    } else {
        return $kbps . "k";
    }
}


/**
 * Форматирует объём данных (в байтах) в человекочитаемый вид
 * 
 * Функция преобразует числовое значение в байтах в строку с единицами измерения,
 * используя либо двоичную систему (KiB, MiB, GiB...) либо десятичную (kB, MB, GB...),
 * в зависимости от настройки системы.
 * 
 * @param mixed $traff Объём данных в байтах (должен быть положительным числом)
 * @return string Отформатированная строка (например: "1.5 GiB", "2.3 MB", "0 B")
 * 
 * @example
 * fbytes(1024)        // "1 KiB" (если KB=1024) или "1.024 kB" (если KB=1000)
 * fbytes(1048576)     // "1 MiB" или "1.049 MB"
 * fbytes(0)           // "0 B"
 */
function fbytes($traff)
{
    // Определяем единицы измерения для двоичной системы (IEC 60027-2)
    // KiB = kibibyte (1024 bytes), MiB = mebibyte (1024^2 bytes), etc.
    $units_IEC = array(
        "",      // bytes
        "Ki",    // kibibytes
        "Mi",    // mebibytes  
        "Gi",    // gibibytes
        "Ti"     // tebibytes
    );

    // Определяем единицы измерения для десятичной системы (SI/metric)
    // kB = kilobyte (1000 bytes), MB = megabyte (1000^2 bytes), etc.
    $units_metric = array(
        "",      // bytes
        "k",     // kilobytes
        "M",     // megabytes
        "G",     // gigabytes
        "T"      // terabytes
    );

    // Проверяем, что входное значение корректно (не пустое и положительное)
    if (!empty($traff) && $traff > 0) {
        // Определяем базу для расчётов: 1024 (двоичная) или 1000 (десятичная)
        // get_const('KB') должен возвращать true для двоичной системы (1024)
        // и false/null для десятичной системы (1000)
        $KB = get_const('KB');
        if ($KB) {
            $KB = 1024;  // Двоичная система (IEC)
        } else {
            $KB = 1000;  // Десятичная система (SI/metric)
        }
        // Выбираем соответствующую систему единиц измерения
        if ($KB == 1024) {
            // Двоичная система (IEC)
            // Определяем индекс единицы измерения: log_KB(traff)
            // Ограничиваем индекс максимальным доступным значением
            $index = min((int)log($traff, $KB), count($units_IEC) - 1);
            // Форматируем результат: значение + пробел + единица + "B"
            $result = round($traff / pow($KB, $index), 3) . ' ' . $units_IEC[$index] . 'B';
        } else {
            // Десятичная система (SI/metric)
            $index = min((int)log($traff, $KB), count($units_metric) - 1);
            $result = round($traff / pow($KB, $index), 3) . ' ' . $units_metric[$index] . 'B';
        }
    } else {
        // Для нулевого или некорректного значения возвращаем "0 B"
        $result = '0 B';
    }
    return $result;
}

function fpkts($packets)
{
    $units = array(
        "",
        "k",
        "M",
        "G",
        "T"
    );
    if (!empty($packets) and $packets > 0) {
        $index = min(((int) log($packets, 1000)), count($units) - 1);
        $result = round($packets / pow(1000, $index), 3) . ' ' . $units[$index] . 'pkt/s';
    } else {
        $result = '0 pkt/s';
    }
    return $result;
}

function checkValidIp($ip) {
    // Проверка IPv4
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return true;
    }
    // Проверка IPv4 с маской (CIDR)
    if (preg_match('/^(\d{1,3}\.){3}\d{1,3}\/\d{1,2}$/', $ip)) {
        $parts = explode('/', $ip);
        if (filter_var($parts[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return true;
        }
    }
    // Проверка IPv6
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        return true;
    }
    return false;
}

function normalizeIpAddress($value) {
    // Приводим к строке и удаляем лишние пробелы
    $value = trim((string)$value);
    // Проверяем наличие символов 'ю', 'Ю' или '>' в строке
    $hasRussianYuOrGreater = preg_match('/[юЮ>]/', $value);
    // Начинаем нормализацию
    $normalized = $value;
    if ($hasRussianYuOrGreater) {
        // ШАГ 1: Находим ПОСЛЕДНЮЮ точку в исходной строке
        $lastDotPos = strrpos($normalized, '.');
        // Если точка найдена - заменяем её на слеш
        if ($lastDotPos !== false) {
            $normalized[$lastDotPos] = '/';
        }
        // ШАГ 2: Заменяем 'ю', 'Ю' и '>' на точки (.)
        $normalized = str_replace(['ю', 'Ю', '>'], '.', $normalized);
    }
    // ШАГ 3: Заменяем 'ж' и 'Ж' на двоеточие (всегда)
    $normalized = str_replace(['ж', 'Ж'], ':', $normalized);
    if (!checkValidIp($normalized)) {
        return '';
    }
    return $normalized;
}

function checkValidMac($mac)
{
    if (!is_string($mac)) return false;

    $mac = trim($mac);

    // Отдельные шаблоны для каждого формата
    $patterns = [
        '/^([0-9A-Fa-f]{2}[:-]){5}[0-9A-Fa-f]{2}$/', // 00:1A:2B:3C:4D:5E
        '/^([0-9a-fA-F]{4}[\\.-]){2}[0-9a-fA-F]{4}$/', // 001A.2B3C.4D5E
        '/^[0-9A-Fa-f]{12}$/' // 001A2B3C4D5E
    ];

    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $mac)) {
            return true;
        }
    }

    return false;
}

function MayBeMac($mac)
{
    if (!is_string($mac)) {
        return;
    }

    // Оставляем только hex-символы
    $hex = preg_replace('/[^0-9a-f]/i', '', trim($mac));

    // Длина: от 2 до 6 октетов (4–12 hex-символов)
    if (!preg_match('/^[0-9a-f]{4,12}$/i', $hex)) {
        return;
    }

    // Чётное количество символов (целые октеты)
    if (strlen($hex) % 2 !== 0) {
        return;
    }

    return mac_dotted2($mac);
}

function mac_dotted2($mac)
{
    if (!is_string($mac)) {
        return;
    }

    // оставляем только hex
    $hex = preg_replace('/[^0-9a-f]/i', '', trim($mac));

    // максимум 6 октетов = 12 hex
    if ($hex === '' || strlen($hex) > 12) {
        return;
    }

    // только целые октеты
    if (strlen($hex) % 2 !== 0) {
        return;
    }

    // разбиваем по 2 символа
    return implode(':', str_split(strtolower($hex), 2));
}


function checkValidHostname($dnsname)
{
    if (empty($dnsname)) {
        return TRUE;
    }

    $host_pattern = "/^(([a-zA-Z0-9]|[a-zA-Z0-9][a-zA-Z0-9\-]*[a-zA-Z0-9])\.)*([A-Za-z0-9]|[A-Za-z0-9][A-Za-z0-9\-]*[A-Za-z0-9])\.?$/";
    if (!preg_match($host_pattern, $dnsname)) {
        $result = FALSE;
    } else {
        $result = TRUE;
    }
    return $result;
}

function replaceSpecialChars($input) {
    // Заменяем ? на _ в любом месте
    $result = str_replace('?', '_', $input);
    // Заменяем * на % только в начале и конце с помощью регулярного выражения
    $result = preg_replace('/\*(?=.*.)/', '%', $result);
    return $result;
}

function searchHostname($db, $id, $hostname)
{
    if (empty($hostname)) {
        return null;
    }

    $domain_zone = get_option($db, 33);
    $full_hostname = rtrim($hostname . '.' . ltrim($domain_zone, '.'), '.');
    
    $result_parts = [];

    // === Поиск A-записей в user_auth ===
    $a_sql = "SELECT id, ip FROM user_auth 
              WHERE deleted = 0 
                AND id != ? 
                AND (dns_name = ? OR dns_name = ?)";
    $a_records = get_records_sql($db, $a_sql, [$id, $hostname, $full_hostname]);
    
    if (!empty($a_records)) {
        $a_list = [];
        foreach ($a_records as $rec) {
            $a_list[] = 'auth_id:' . $rec['id'] . ' ip: ' . $rec['ip'];
        }
        $result_parts[] = 'A-record: ' . implode('; ', $a_list) . ';';
    }

    // === Поиск CNAME-записей в user_auth_alias ===
    $cname_sql = "SELECT auth_id FROM user_auth_alias 
                  WHERE auth_id != ? 
                    AND (alias = ? OR alias = ?)";
    $cname_records = get_records_sql($db, $cname_sql, [$id, $hostname, $full_hostname]);
    
    if (!empty($cname_records)) {
        $cname_list = [];
        foreach ($cname_records as $rec) {
            $cname_list[] = 'auth_id:' . $rec['auth_id'];
        }
        $result_parts[] = 'CNAME-record: ' . implode(';', $cname_list) . ';';
    }

    return !empty($result_parts) ? trim(implode(' ', $result_parts)) : '';
}

function checkUniqHostname($db, $id, $hostname)
{
    if (empty($hostname)) {
        return true;
    }

    $domain_zone = get_option($db, 33);
    $full_hostname = rtrim($hostname . '.' . ltrim($domain_zone, '.'), '.');

    // Проверка A-записей в user_auth
    $count_a = get_count_records($db, 'user_auth', 
        'deleted = 0 AND id != ? AND (dns_name = ? OR dns_name = ?)', 
        [$id, $hostname, $full_hostname]
    );
    
    if ($count_a > 0) {
        return false;
    }

    // Проверка CNAME-записей в user_auth_alias
    $count_cname = get_count_records($db, 'user_auth_alias', 
        'auth_id != ? AND (alias = ? OR alias = ?)', 
        [$id, $hostname, $full_hostname]
    );
    
    if ($count_cname > 0) {
        return false;
    }

    return true;
}

// Транслитерация строк.
function transliterate($string, $gost = false)
{
    if ($gost) {
        $replace = array(
            "А" => "A",
            "а" => "a",
            "Б" => "B",
            "б" => "b",
            "В" => "V",
            "в" => "v",
            "Г" => "G",
            "г" => "g",
            "Д" => "D",
            "д" => "d",
            "Е" => "E",
            "е" => "e",
            "Ё" => "E",
            "ё" => "e",
            "Ж" => "Zh",
            "ж" => "zh",
            "З" => "Z",
            "з" => "z",
            "И" => "I",
            "и" => "i",
            "Й" => "I",
            "й" => "i",
            "К" => "K",
            "к" => "k",
            "Л" => "L",
            "л" => "l",
            "М" => "M",
            "м" => "m",
            "Н" => "N",
            "н" => "n",
            "О" => "O",
            "о" => "o",
            "П" => "P",
            "п" => "p",
            "Р" => "R",
            "р" => "r",
            "С" => "S",
            "с" => "s",
            "Т" => "T",
            "т" => "t",
            "У" => "U",
            "у" => "u",
            "Ф" => "F",
            "ф" => "f",
            "Х" => "Kh",
            "х" => "kh",
            "Ц" => "Tc",
            "ц" => "tc",
            "Ч" => "Ch",
            "ч" => "ch",
            "Ш" => "Sh",
            "ш" => "sh",
            "Щ" => "Shch",
            "щ" => "shch",
            "Ы" => "Y",
            "ы" => "y",
            "Э" => "E",
            "э" => "e",
            "Ю" => "Iu",
            "ю" => "iu",
            "Я" => "Ia",
            "я" => "ia",
            "ъ" => "",
            "ь" => ""
        );
    } else {
        $arStrES = array(
            "ае",
            "уе",
            "ое",
            "ые",
            "ие",
            "эе",
            "яе",
            "юе",
            "ёе",
            "ее",
            "ье",
            "ъе",
            "ый",
            "ий"
        );
        $arStrOS = array(
            "аё",
            "уё",
            "оё",
            "ыё",
            "иё",
            "эё",
            "яё",
            "юё",
            "ёё",
            "её",
            "ьё",
            "ъё",
            "ый",
            "ий"
        );
        $arStrRS = array(
            "а$",
            "у$",
            "о$",
            "ы$",
            "и$",
            "э$",
            "я$",
            "ю$",
            "ё$",
            "е$",
            "ь$",
            "ъ$",
            "@",
            "@"
        );

        $replace = array(
            "А" => "A",
            "а" => "a",
            "Б" => "B",
            "б" => "b",
            "В" => "V",
            "в" => "v",
            "Г" => "G",
            "г" => "g",
            "Д" => "D",
            "д" => "d",
            "Е" => "Ye",
            "е" => "e",
            "Ё" => "Ye",
            "ё" => "e",
            "Ж" => "Zh",
            "ж" => "zh",
            "З" => "Z",
            "з" => "z",
            "И" => "I",
            "и" => "i",
            "Й" => "Y",
            "й" => "y",
            "К" => "K",
            "к" => "k",
            "Л" => "L",
            "л" => "l",
            "М" => "M",
            "м" => "m",
            "Н" => "N",
            "н" => "n",
            "О" => "O",
            "о" => "o",
            "П" => "P",
            "п" => "p",
            "Р" => "R",
            "р" => "r",
            "С" => "S",
            "с" => "s",
            "Т" => "T",
            "т" => "t",
            "У" => "U",
            "у" => "u",
            "Ф" => "F",
            "ф" => "f",
            "Х" => "Kh",
            "х" => "kh",
            "Ц" => "Ts",
            "ц" => "ts",
            "Ч" => "Ch",
            "ч" => "ch",
            "Ш" => "Sh",
            "ш" => "sh",
            "Щ" => "Shch",
            "щ" => "shch",
            "Ъ" => "",
            "ъ" => "",
            "Ы" => "Y",
            "ы" => "y",
            "Ь" => "",
            "ь" => "",
            "Э" => "E",
            "э" => "e",
            "Ю" => "Yu",
            "ю" => "yu",
            "Я" => "Ya",
            "я" => "ya",
            "@" => "y",
            "$" => "ye"
        );

        $string = str_replace($arStrES, $arStrRS, $string);
        $string = str_replace($arStrOS, $arStrRS, $string);
    }

    return strtr($string, $replace);
}

function cidrToRange($cidr)
{
    $range = array();
    $cidr = explode('/', $cidr);
    $mask = isset($cidr[1]) ? (int)$cidr[1] : 32;
    if ($mask > 32) $mask = 32;

    $start = ip2long($cidr[0]) & (-1 << (32 - $mask));
    $stop = $start + (1 << (32 - $mask)) - 1;

    $range[0] = long2ip($start);
    $range[1] = long2ip($stop);
    $range[2] = $mask;

    // DHCP: выделяем половину диапазона по центру
    $total_hosts = $stop - $start;
    $dhcp_size = (int) round($total_hosts / 2.0);
    $dhcp_offset = (int) round($dhcp_size / 2.0);
    $dhcp_start = $start + $dhcp_offset;

    $range[3] = long2ip($dhcp_start);
    $range[4] = long2ip($dhcp_start + $dhcp_size);
    $range[5] = long2ip($start + 1);

    return $range;
}

function crypt_string($simple_string = '')
{
    if ($simple_string === '') {
        return '';
    }
    // Storin gthe cipher method
    $ciphering = "aes-128-cbc";
    // Using OpenSSl Encryption method
    $iv_length = openssl_cipher_iv_length($ciphering);
    $options = 0;
    // Using openssl_encrypt() function to encrypt the data
    return openssl_encrypt($simple_string, $ciphering, ENCRYPTION_KEY, $options, ENCRYPTION_IV);
}

function decrypt_string($crypted_string)
{
    // Storin gthe cipher method
    $ciphering = "aes-128-cbc";
    // Using OpenSSl Encryption method
    $iv_length = openssl_cipher_iv_length($ciphering);
    $options = 0;
    // Using openssl_decrypt() function to decrypt the data
    return  openssl_decrypt($crypted_string, $ciphering, ENCRYPTION_KEY, $options, ENCRYPTION_IV);
}

function print_instance_select($db, $instance_name, $instance_value)
{   
    echo "<select id=\"" . htmlspecialchars($instance_name) . "\" name=\"" . htmlspecialchars($instance_name) . "\">\n";
    $t_instance = get_records_sql($db, "SELECT id, name, description FROM filter_instances ORDER BY id");
    foreach ($t_instance as $row) {
        print_select_item($row['name'], $row['id'], $instance_value);
    }
    echo "</select>\n";
}

function get_subnet_description($db, $subnet_id)
{   
    if (empty($subnet_id)) {
        return '';
    }
    
    $subnet = get_record_sql($db, 'SELECT * FROM subnets WHERE id = ?', [(int)$subnet_id]);
    if (empty($subnet)) {
        return '';
    }
    
    $result = $subnet['subnet'] . '&nbsp;(' . $subnet['description'] . ')';
    return $result;
}

function get_filter_instance_description($db, $instance_id)
{   
    if (empty($instance_id)) {
        return '';
    }
    
    $instance = get_record_sql($db, 'SELECT * FROM filter_instances WHERE id = ?', [(int)$instance_id]);
    if (empty($instance)) {
        return '';
    }
    
    $result = $instance['name'] . '&nbsp;(' . $instance['description'] . ')';
    return $result;
}


function print_add_gw_subnets($db, $device_id, $gs_name)
{   
    echo "<select id=\"" . htmlspecialchars($gs_name) . "\" name=\"" . htmlspecialchars($gs_name) . "\">\n";
    $t_gs = get_records_sql($db, 
        "SELECT id, subnet, description FROM subnets 
         WHERE subnets.free = 0 
           AND subnets.id NOT IN (SELECT subnet_id FROM gateway_subnets WHERE gateway_subnets.device_id = ?) 
         ORDER BY subnet", 
        [(int)$device_id]
    );
    
    if (!empty($t_gs)) {
        foreach ($t_gs as $row) {
            $display = htmlspecialchars($row['subnet']) . '(' . htmlspecialchars($row['description']) . ')';
            print_select_item($display, $row['id'], 0);
        }
    }
    echo "</select>\n";
}

function print_add_gw_instances($db, $device_id, $gs_name)
{
    echo "<select id=\"" . htmlspecialchars($gs_name) . "\" name=\"" . htmlspecialchars($gs_name) . "\">\n";
    $t_gs = get_records_sql($db,
        "SELECT id, name, description FROM filter_instances 
         WHERE filter_instances.id NOT IN (SELECT instance_id FROM device_filter_instances WHERE device_filter_instances.device_id = ?) 
         ORDER BY name",
        [(int)$device_id]
    );
    
    if (!empty($t_gs)) {
        foreach ($t_gs as $row) {
            $display = htmlspecialchars($row['name']) . '(' . htmlspecialchars($row['description']) . ')';
            print_select_item($display, $row['id'], 0);
        }
    }
    echo "</select>\n";
}

function ninety_percent_rounded($number) {
    if (!is_numeric($number)) {
        return 0;
    }
    
    $ninety_percent = $number * 0.9;
    // Округляем до ближайшего десятка
    return round($ninety_percent / 10) * 10;
}

function print_add_dev_interface($db, $device_id, $int_list, $int_name)
{
    echo "&nbsp;<select id=\"" . htmlspecialchars($int_name) . "\" name=\"" . htmlspecialchars($int_name) . "\">\n";
    
    $t_int = get_records_sql($db, 
        "SELECT * FROM device_l3_interfaces WHERE device_id = ?", 
        [(int)$device_id]
    );
    
    $int_exists = [];
    if (!empty($t_int)) {
        foreach ($t_int as $interface) {
            $int_exists[$interface['snmpin']] = $interface;
        }
    }
    
    foreach ($int_list as $interface) {
        if (!empty($int_exists[$interface['index']])) {
            continue;
        }
        
        $display_value = WEB_select_item_lan;
        if ($interface['interface_type'] == 1) {
            $display_value = WEB_select_item_wan;
        }
        
        // Отображаемое значение (видит пользователь) — экранируем
        $display_str = htmlspecialchars($interface['name']) . '&nbsp;|' . 
                      htmlspecialchars($interface['ip']) . '&nbsp;|' . 
                      htmlspecialchars(kbps_to_bitrate($interface['speed'])) . '|' .
                      htmlspecialchars($display_value);
        
        // Значение (отправляется на сервер) — НЕ экранируем
        $value = $interface['name'] . ';' . 
                $interface['index'] . ';' . 
                $interface['interface_type'] . ';' .
                ninety_percent_rounded($interface['speed']);

        print_select_item($display_str, $value, 0);
    }
    echo "</select>\n";
}

function print_ou_select_recursive($db, $ou_name, $ou_value, $parent_id = null, $level = 0, $hide_zero_id = false)
{
    // Ограничение глубины рекурсии: не более 3 уровней (0, 1, 2 → max level=2, следующий вызов будет level=3 и остановится)
    if ($level > 2) {
        return;
    }

    $params = [];

    if ($parent_id === null) {
        $sql = "SELECT id, parent_id, ou_name FROM ou WHERE (parent_id IS NULL OR parent_id = 0) ";
    } else {
        $sql = "SELECT id, parent_id, ou_name FROM ou WHERE parent_id = ? ";
        $params[] = (int)$parent_id;
    }

    if ($hide_zero_id) {
        $sql .= " AND id != 0";
    }

    $sql .= " ORDER BY ou_name";

    $items = get_records_sql($db, $sql, $params);

    if (empty($items)) {
        return;
    }

    foreach ($items as $row) {
        $indent = str_repeat("&nbsp;&nbsp;&nbsp;", $level);
        $prefix = ($level > 0) ? $indent . "-&nbsp;" : "";
        $display_name = $prefix . htmlspecialchars($row['ou_name']);
        print_select_item($display_name, $row['id'], $ou_value);

        // Рекурсивный вызов — только если уровень < 3
        if ($level < 2) { // потому что следующий уровень будет $level + 1 = 3 → запрещён
            print_ou_select_recursive($db, $ou_name, $ou_value, $row['id'], $level + 1, $hide_zero_id);
        }
    }
}
    
function print_ou_select($db, $ou_name, $ou_value)
{
    echo "<select id=\"" . htmlspecialchars($ou_name) . "\" name=\"" . htmlspecialchars($ou_name) . "\">\n";
    print_ou_select_recursive($db, $ou_name, $ou_value, null, 0, false);
    echo "</select>\n";
}

function print_ou_set($db, $ou_name, $ou_value)
{
    echo "<select id=\"" . htmlspecialchars($ou_name) . "\" name=\"" . htmlspecialchars($ou_name) . "\">\n";
    print_ou_select_recursive($db, $ou_name, $ou_value, null, 0, true);
    echo "</select>\n";
}

function print_acl_select($db, $acl_name, $acl_value)
{
    echo "<select id=\"" . htmlspecialchars($acl_name) . "\" name=\"" . htmlspecialchars($acl_name) . "\">\n";
    $t_acl = get_records_sql($db, "SELECT id, name FROM acl ORDER BY id");
    if (!empty($t_acl)) {
        foreach ($t_acl as $row) {
            print_select_item(htmlspecialchars($row['name']), $row['id'], $acl_value);
        }
    }
    echo "</select>\n";
}

function print_device_ip_select($db, $ip_name, $ip, $user_id)
{
    echo "<select id=\"" . htmlspecialchars($ip_name) . "\" name=\"" . htmlspecialchars($ip_name) . "\">\n";
    $auth_list = get_records_sql($db, "SELECT ip FROM user_auth WHERE user_id = ? AND deleted = 0 ORDER BY ip_int", [(int)$user_id]);
    if (!empty($auth_list)) {
        foreach ($auth_list as $row) {
            // IP-адреса не требуют htmlspecialchars (они безопасны по формату)
            print_select_item($row['ip'], $row['ip'], $ip);
        }
    }
    echo "</select>\n";
}

function print_subnet_select_office($db, $subnet_name, $subnet_value)
{
    echo "<select id=\"" . htmlspecialchars($subnet_name) . "\" name=\"" . htmlspecialchars($subnet_name) . "\">\n";
    $t_subnet = get_records_sql($db, "SELECT id, subnet FROM subnets WHERE office = 1 ORDER BY ip_int_start");
    print_select_item(WEB_select_item_all_ips, 0, $subnet_value);
    if (!empty($t_subnet)) {
        foreach ($t_subnet as $row) {
            print_select_item(htmlspecialchars($row['subnet']), $row['id'], $subnet_value);
        }
    }
    echo "</select>\n";
}

function print_subnet_select_office_splitted($db, $subnet_name, $subnet_value)
{
    echo "<select id=\"" . htmlspecialchars($subnet_name) . "\" name=\"" . htmlspecialchars($subnet_name) . "\">\n";
    
    $t_subnet = get_records_sql($db, "SELECT id, subnet, ip_int_start, ip_int_stop FROM subnets WHERE office = 1 ORDER BY ip_int_start");
    
    print_select_item(WEB_select_item_all_ips, 0, $subnet_value);

    foreach ($t_subnet as $row) {
        // Основная подсеть
        print_select_item(htmlspecialchars($row['subnet']), $row['subnet'], $subnet_value);

        $cidr = cidrToRange($row['subnet']);
        
        // $cidr[2] — это маска (например, 20)
        if (!empty($cidr[2]) && $cidr[2] < 24) {
            $f_start_ip = $row['ip_int_start'];
            $f_stop_ip = $row['ip_int_stop'];

            // Выравниваем начало до границы /24
            $f_start_ip = floor($f_start_ip / 256) * 256;

            while ($f_start_ip <= $f_stop_ip) {
                $next_block_end = $f_start_ip + 255;
                if ($next_block_end > $f_stop_ip) {
                    break;
                }

                $ip_24 = long2ip($f_start_ip) . "/24";
                $display = "&nbsp;&nbsp;-&nbsp;" . htmlspecialchars($ip_24);
                print_select_item($display, $ip_24, $subnet_value);

                $f_start_ip += 256;
            }
        }
    }
    echo "</select>\n";
}

function print_loglevel_select($item_name, $value)
{
    echo "<select id=\"" . htmlspecialchars($item_name) . "\" name=\"" . htmlspecialchars($item_name) . "\">\n";
    print_select_item('Error', L_ERROR, $value);
    print_select_item('Warning', L_WARNING, $value);
    print_select_item('Info', L_INFO, $value);
    print_select_item('Verbose', L_VERBOSE, $value);
    print_select_item('Debug', L_DEBUG, $value);
    echo "</select>\n";
}

function print_timeshift_select($value)
{
    echo "<select id=\"date_shift\" name=\"date_shift\" onchange=\"updateDates()\">\n";
    print_select_item('-', '-', $value);
    print_select_item(WEB_date_shift_hour, 'h', $value);
    print_select_item(WEB_date_shift_8hour, '8h', $value);
    print_select_item(WEB_date_shift_day, 'd', $value);
    print_select_item(WEB_date_shift_month, 'm', $value);
    echo "</select>\n";
}

function print_date_fields($date1,$date2,$date_shift)
{
print WEB_log_start_date.'&nbsp'; print '<input type="datetime-local" name="date_start" id="date_start" value="'.$date1.'" onchange="SetDateShiftCustom()"/>';
print WEB_log_stop_date.'&nbsp'; print '<input type="datetime-local" name="date_stop" id="date_stop" value="'.$date2.'" onchange="SetDateShiftCustom()"/>';
print WEB_date_shift.'&nbsp'; print_timeshift_select($date_shift);
}

function reencodeurl($url)
{
    $url_arr = explode('?', $url);
    $fpage = $url_arr[0];
    if (isset($url_arr[1])) {
        $params = $url_arr[1];
        $params_arr = explode('&', $params);
        $new_params = '';
        foreach ($params_arr as $row) {
            $param = explode('=', $row);
            $key = $param[0];
            $value = urlencode(urldecode($param[1]));
            $new_params .= "&" . $key . "=" . $value;
        }
        $new_params = preg_replace('/^&/', '', $new_params);
    } else {
        $new_params = '=';
    }
    if ($new_params === '=') {
        $new_url = $fpage;
    } else {
        $new_url = $fpage . "?" . $new_params;
    }
    return $new_url;
}

function print_submenu_url($display_name, $page, $current_page, $last)
{
    $url_arr = explode('?', $page);
    $fpage = $url_arr[0];
    $new_url = reencodeurl($page);
    if ($fpage === $current_page) {
        print "<b>$display_name</b>";
    } else {
        print "<a href='" . $new_url . "'> $display_name </a>";
    }
    if (!isset($last) or $last == 0) {
        print '<span class="sep">|</span>';   /* hidden by eye.css, visible without styles */
    }
}

function print_url($display_name, $page, $class = '')
{
    print create_url($display_name, $page, $class);
}

// the same difference between a text and a markup as between create_url() and create_url_html()
function print_url_html($display_html, $page, $class = '')
{
    print create_url_html($display_html, $page, $class);
}

// A text of a record, of a network answer or of a log as it must be seen in a table cell or
// in an attribute of html: tags and quotes of such a text are not a markup of eye
function esc($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function create_url($display_name, $page, $class = ''): string
{
    // the name of a link is a text of a record: an empty field of an old row is null, so the
    // values are made strings here instead of raising a type error, and a text of a record is
    // escaped, it may carry anything a subscriber was named with
    return create_url_html(htmlspecialchars((string)$display_name, ENT_QUOTES, 'UTF-8'), $page, $class);
}

// A link whose name is already a markup of eye itself, a check mark of a yes or no field for
// example: create_url() of such a name would print its tags as a text of the link
function create_url_html($display_html, $page, $class = ''): string
{
    $href = reencodeurl((string)$page);

    $attrs = 'href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '"';
    if ((string)$class !== '') {
        $attrs .= ' class="' . htmlspecialchars((string)$class, ENT_QUOTES, 'UTF-8') . '"';
    }

    return '<a ' . $attrs . '>' . $display_html . '</a>';
}

function print_log_submenu($current_page)
{
    print "<div id='submenu'>\n";
    print_submenu_url(WEB_submenu_dhcp_log, '/admin/logs/dhcp.php', $current_page, 0);
    print_submenu_url(WEB_submenu_work_log, '/admin/logs/index.php', $current_page, 0);
    print_submenu_url(WEB_submenu_user_log, '/admin/logs/user.php', $current_page, 0);
    print_submenu_url(WEB_submenu_mac_history, '/admin/logs/mac.php', $current_page, 0);
    print_submenu_url(WEB_submenu_ip_history, '/admin/logs/ip.php', $current_page, 0);
    print_submenu_url(WEB_submenu_mac_unknown, '/admin/logs/unknown.php', $current_page, 0);
    print_submenu_url(WEB_submenu_traffic, '/admin/logs/detaillog.php', $current_page, 0);
    print_submenu_url(WEB_submenu_syslog, '/admin/logs/syslog.php', $current_page, 1);
    print "</div>\n";
}

function print_control_submenu($current_page)
{
    print "<div id='submenu'>\n";
    print_submenu_url(WEB_submenu_control, '/admin/customers/control.php', $current_page, 0);
    print_submenu_url(WEB_submenu_network, '/admin/customers/index-subnets.php', $current_page, 0);
    print_submenu_url(WEB_submenu_network_stats, '/admin/customers/control-subnets-usage.php', $current_page, 0);
    print_submenu_url(WEB_submenu_options, '/admin/customers/control-options.php', $current_page, 0);
    print_submenu_url(WEB_submenu_customers, '/admin/customers/index.php', $current_page, 0);
    print_submenu_url(WEB_submenu_buildings, '/admin/customers/building.php', $current_page, 0);
    print_submenu_url(WEB_submenu_device_models, '/admin/customers/devmodels.php', $current_page, 0);
    // the names of the zabbix macros and of the zabbix tags are edited in the settings
    if (is_zabbix_enabled()) {
        print_submenu_url(WEB_submenu_zabbix_macros, '/admin/customers/zabbixmacros.php', $current_page, 0);
        print_submenu_url(WEB_submenu_zabbix_tags, '/admin/customers/zabbixtags.php', $current_page, 0);
    }
    print_submenu_url(WEB_submenu_vendors, '/admin/customers/devvendors.php', $current_page, 1);
    print "</div>\n";
}

function print_filters_submenu($current_page)
{
    print "<div id='submenu'>\n";
    print_submenu_url(WEB_submenu_filter_list, '/admin/filters/index.php', $current_page, 0);
    print_submenu_url(WEB_submenu_filter_group, '/admin/filters/groups.php', $current_page, 0);
    print_submenu_url(WEB_submenu_filter_ipset, '/admin/filters/ipsets.php', $current_page, 0);
    print_submenu_url(WEB_submenu_filter_instances, '/admin/filters/instances.php', $current_page, 1);
    print "</div>\n";
}

function print_reports_submenu($current_page)
{
    print "<div id='submenu'>\n";
    print_submenu_url(WEB_submenu_traffic_ip_report, '/admin/reports/index-full.php', $current_page, 0);
    print_submenu_url(WEB_submenu_traffic_login_report, '/admin/reports/index.php', $current_page, 0);
    print_submenu_url(WEB_submenu_traffic_wan_report, '/admin/reports/wan.php', $current_page, 1);
    print "</div>\n";
}

function print_trafdetail_submenu($current_page, $params, $description)
{
    print "<div id='subsubmenu'>\n";
    print "$description\n";
    print_submenu_url(WEB_submenu_traffic_top10, '/admin/reports/userdaydetail.php' . "?$params", $current_page, 0);
    print_submenu_url(WEB_submenu_detail_log, '/admin/reports/userdaydetaillog.php' . "?$params", $current_page, 1);
    print "</div>\n";
}

function print_device_submenu($current_page)
{
    print "<div id='submenu'>\n";
    print_submenu_url(WEB_submenu_net_devices, '/admin/devices/index.php', $current_page, 0);
    print_submenu_url(WEB_submenu_passive_net_devices, '/admin/devices/index-passive.php', $current_page, 0);
    print_submenu_url(WEB_submenu_hierarchy, '/admin/devices/index-tree.php', $current_page, 0);
    print_submenu_url(WEB_submenu_ports_vlan, '/admin/devices/portsbyvlan.php', $current_page, 1);
    print "</div>\n";
}

function open_window_url($url)
{
    return "window.open('" . $url . "', '_blank');";
}

function print_editdevice_submenu($current_page, $id, $dev_type, $dev_name = NULL)
{
    print "<div id='subsubmenu'>\n";
    $dev_id = '';
    if (isset($id)) {
        $dev_id = '?id=' . $id;
    }
    if (!empty($dev_name)) {
        print "<b>" . esc($dev_name) . "::</b>";
    }
    print_submenu_url(WEB_submenu_options, '/admin/devices/editdevice.php' . $dev_id, $current_page, 0);
    if ($dev_type <= 2) {
        print_submenu_url(WEB_submenu_ports, '/admin/devices/switchport.php' . $dev_id, $current_page, 0);
        print_submenu_url(WEB_submenu_state, '/admin/devices/switchstatus.php' . $dev_id, $current_page, 0);
        print_submenu_url(WEB_submenu_connections, '/admin/devices/switchport-conn.php' . $dev_id, $current_page, 1);
    }
    print "</div>\n";
}

function print_ip_submenu($current_page)
{
    global $config;
    print "<div id='submenu'>\n";
    print_submenu_url(WEB_submenu_ip_list, '/admin/iplist/index.php', $current_page, 0);
    if (is_monitoring_enabled()) {
        print_submenu_url(WEB_submenu_monitoring, '/admin/iplist/monitoring.php', $current_page, 0);
        }
    print_submenu_url(WEB_submenu_doubles, '/admin/iplist/doubles.php', $current_page, 0);
    print_submenu_url(WEB_submenu_deleted, '/admin/iplist/deleted.php', $current_page, 0);
    print_submenu_url(WEB_submenu_auto_rules, '/admin/iplist/auto_rules.php', $current_page, 1);
    print "</div>\n";
}

// Name of the host of the monitoring system: a monitored record is a device of eye,
// its name in the monitoring system is the name of the device, the same rule is used
// by gen_nagios_config.pl and by sync_zabbix.pl
function get_monitoring_name($device)
{
    if (!empty($device['device_name'])) {
        return $device['device_name'];
    }

    if (!empty($device['id'])) {
        return 'device_' . (int)$device['id'];
    }

    return null;
}

// monitoring system is configured
function is_monitoring_enabled()
{
    global $config;
    if (!isset($config["monitoring_system"])) {
        return false;
    }
    if (mb_strtolower(trim((string)$config["monitoring_system"])) == 'none') {
        return false;
    }
    return true;
}

// Nagios is selected as the monitoring system and the api is configured
function is_nagios_enabled()
{
    global $config;
    if (!isset($config["monitoring_system"])) {
        return false;
    }
    if (mb_strtolower(trim((string)$config["monitoring_system"])) !== 'nagios') {
        return false;
    }
    return true;
}

// Address of the zabbix site, the api endpoint is stored in the config option 75
function zabbix_site_url($api_url)
{
    $api_url = trim((string)$api_url);
    if ($api_url === '') {
        return NULL;
    }
    $site_url = preg_replace('#/?api_jsonrpc\.php$#', '', $api_url);
    $site_url = rtrim($site_url, '/');
    return $site_url === '' ? NULL : $site_url;
}

// Zabbix is selected as the monitoring system and the api is configured
function is_zabbix_enabled()
{
    global $config;
    if (!isset($config["monitoring_system"])) {
        return false;
    }
    if (mb_strtolower(trim((string)$config["monitoring_system"])) !== 'zabbix') {
        return false;
    }
    if (empty($config["zabbix_api_url"]) or empty($config["zabbix_api_key"])) {
        return false;
    }
    return true;
}

// Link to the zabbix host, the host name is the same as in the sync_zabbix script
function get_zabbix_host_link($hostname)
{
    global $config;
    if (!is_zabbix_enabled() or $hostname === '' or $hostname === null) {
        return NULL;
    }
    return $config["zabbix_url"] . '/zabbix.php?action=host.view&filter_name=' . rawurlencode($hostname);
}

// Link to the host page of the monitoring system selected in the config options
function get_host_monitoring_link($db, $device)
{
    if (is_zabbix_enabled()) {
        // the name of the host is built by the rule of the zabbix export
        $hostname = zabbix_device_host_name($device);
        if ($hostname === '' or $hostname === null) {
            return NULL;
        }

        return get_zabbix_host_link($hostname);
    }

    $hostname = get_monitoring_name($device);
    if ($hostname === '' or $hostname === null) {
        return NULL;
    }

    $monitoring_system = get_option($db, 74);
    if ($monitoring_system === NULL or mb_strtolower(trim((string)$monitoring_system)) === 'nagios') {
        $nagios_url = get_const('nagios_url');
        if ($nagios_url !== NULL && $nagios_url !== '') {
            return $nagios_url . 'status.cgi?host=' . rawurlencode($hostname);
        }
    }

    return NULL;
}

// Save the previous value of the monitoring field before changing it.
// The sync script disables the host in the monitoring system when monitoring_old=1 and monitoring=0
function set_monitoring(&$new, $current_monitoring, $new_monitoring)
{
    $current = (int)$current_monitoring;
    $value = (int)$new_monitoring;
    if ($current !== $value) {
        $new['monitoring_old'] = $current;
    }
    $new['monitoring'] = $value;
}

// Equipment of the user: the device of eye which carries the parameters of the
// monitoring system for the addresses of this user
function get_user_device($db, $user_id, $exclude_device_id = 0)
{
    $user_id = (int)$user_id;
    if ($user_id <= 0) {
        return null;
    }

    $device = get_record_sql($db,
        "SELECT * FROM devices WHERE user_id = ? AND deleted = 0 AND id <> ? ORDER BY id LIMIT 1",
        [$user_id, (int)$exclude_device_id]);

    return empty($device) ? null : $device;
}

function get_ou($db, $ou_value)
{
    if (!isset($ou_value)) {
        return null;
    }
    
    $ou_name = get_record_sql($db, "SELECT ou_name FROM ou WHERE id = ?", [(int)$ou_value]);
    if (empty($ou_name)) {
        return null;
    }
    
    return $ou_name['ou_name'];
}

// the organizational unit as a link to its form
function get_ou_link($db, $ou_id, $class = '')
{
    $page = '/admin/groups/edit_group.php?id=' . (int)$ou_id;
    return create_url(get_ou($db, $ou_id), $page, $class);
}

// the page where the parameters of a device model are edited, the templates of zabbix
// live in the same form
function get_device_model_page($model_id)
{
    return '/admin/customers/editmodel.php?id=' . (int)$model_id;
}

// the name of a device model as a link to its form
function get_device_model_link($db, $model_value, $class = '')
{
    if (empty($model_value)) {
        return '';
    }

    $name = get_device_model_name($db, $model_value);
    if ($name === '') {
        return '';
    }

    return create_url($name, get_device_model_page($model_value), $class);
}

function get_device_model($db, $model_value)
{
    if (!isset($model_value)) {
        return null;
    }
    
    $model_name = get_record_sql($db, "SELECT model_name FROM device_models WHERE id = ?", [(int)$model_value]);
    if (empty($model_name)) {
        return null;
    }
    
    return $model_name['model_name'];
}

function get_device_model_name($db, $model_value)
{   
    if (!isset($model_value)) {
        return '';
    }
    
    $model_name = get_record_sql($db, 
        "SELECT M.id, M.model_name, V.name 
         FROM device_models M, vendors V 
         WHERE M.vendor_id = V.id AND M.id = ?", 
        [(int)$model_value]
    );
    
    if (empty($model_name)) {
        return '';
    }
    
    return $model_name['name'] . ' ' . $model_name['model_name'];
}

function get_device_model_vendor($db, $model_value)
{   
    if (!isset($model_value)) {
        return '';
    }
    
    $model_name = get_record_sql($db, "SELECT vendor_id FROM device_models WHERE id = ?", [(int)$model_value]);
    if (empty($model_name)) {
        return '';
    }
    
    return $model_name['vendor_id'];
}

function get_building($db, $building_value)
{
    if (!isset($building_value)) {
        return null;
    }
    
    $building_name = get_record_sql($db, "SELECT name FROM building WHERE id = ?", [(int)$building_value]);
    if (empty($building_name)) {
        return null;
    }
    
    return $building_name['name'];
}

function print_filter_group_select($db, $group_name, $group_value, $disabled = 0)
{
    $disabled_attr = $disabled ? 'disabled' : '';
    echo "<select id=\"" . htmlspecialchars($group_name) . "\" name=\"" . htmlspecialchars($group_name) . "\" {$disabled_attr}>\n";
    $t_group = get_records_sql($db, "SELECT id, group_name FROM group_list ORDER BY group_name");
    
    foreach ($t_group as $row) {
        print_select_item(htmlspecialchars($row['group_name']), $row['id'], $group_value);
    }
    echo "</select>\n";
}

function print_building_select($db, $building_name, $building_value)
{
    echo "<select id=\"" . htmlspecialchars($building_name) . "\" name=\"" . htmlspecialchars($building_name) . "\">\n";
    print_select_item(WEB_select_item_all, 0, $building_value);
    $t_building = get_records_sql($db, "SELECT id, name FROM building ORDER BY name");
    
    foreach ($t_building as $row) {
        print_select_item(htmlspecialchars($row['name']), $row['id'], $building_value);
    }
    echo "</select>\n";
}

function print_device_model_select($db, $devmodel_name, $devmodel_value, $dev_filter = '', $vendor_id = NULL)
{
    // the list of models is long, it is searchable and takes the whole cell
    echo "<select id=\"" . htmlspecialchars($devmodel_name) . "\" name=\"" . htmlspecialchars($devmodel_name) . "\" class=\"js-select-single\">\n";
    print_select_item(WEB_select_item_all, -1, $devmodel_value);

    $vendor_filter = "";
    if (!empty($vendor_id)) { $vendor_filter = " AND M.vendor_id = $vendor_id";  }
    $mSQL = "SELECT M.id, V.name, M.model_name FROM device_models M, vendors V WHERE M.vendor_id = V.id $vendor_filter";

    $t_devmodel = get_records_sql($db, $mSQL . " ORDER BY V.name, M.model_name" );

    if (!empty($t_devmodel)) {
        foreach ($t_devmodel as $row) {
            $display = htmlspecialchars($row['name']) . " " . htmlspecialchars($row['model_name']);
            print_select_item($display, $row['id'], $devmodel_value);
        }
    }
    echo "</select>\n";
}

function print_devmodels_select($db, $devmodel_name, $devmodel_value, $dev_filter = 'device_type<=2', $vendor_id = NULL)
{
    // the list of models is long, it is searchable and takes the whole cell
    echo "<select id=\"" . htmlspecialchars($devmodel_name) . "\" name=\"" . htmlspecialchars($devmodel_name) . "\" class=\"js-select-single\">\n";
    print_select_item(WEB_select_item_all, -1, $devmodel_value);

    $vendor_filter = "";
    if (!empty($vendor_id)) { $vendor_filter = " AND vendor_id = $vendor_id";  }
    $mSQL = "SELECT M.id, V.name, M.model_name 
         FROM device_models M, vendors V 
         WHERE M.vendor_id = V.id 
           AND M.id IN (SELECT device_model_id FROM devices WHERE $dev_filter $vendor_filter)";

    $t_devmodel = get_records_sql($db, $mSQL . " ORDER BY V.name, M.model_name" );

    if (!empty($t_devmodel)) {
        foreach ($t_devmodel as $row) {
            $display = htmlspecialchars($row['name']) . " " . htmlspecialchars($row['model_name']);
            print_select_item($display, $row['id'], $devmodel_value);
        }
    }
    echo "</select>\n";
}

function print_devtypes_select($db, $devtype_name, $devtype_value, $mode)
{
    echo "<select id=\"" . htmlspecialchars($devtype_name) . "\" name=\"" . htmlspecialchars($devtype_name) . "\">\n";
    print_select_item(WEB_select_item_all, -1, $devtype_value);

    $filter = '';
    if (!empty($mode)) {
        $filter = "WHERE $mode";
    }
    $lang_column = 'name_' . HTML_LANG;
    $t_devtype = get_records_sql($db, "SELECT id, $lang_column FROM device_types $filter ORDER BY $lang_column");
    if (!empty($t_devtype)) {
        foreach ($t_devtype as $row) {
            print_select_item(htmlspecialchars($row[$lang_column]), $row['id'], $devtype_value);
        }
    }
    echo "</select>\n";
}

function print_devtype_select($db, $devtype_name, $devtype_value)
{
    echo "<select id=\"" . htmlspecialchars($devtype_name) . "\" name=\"" . htmlspecialchars($devtype_name) . "\">\n";
    
    $lang_column = 'name_' . HTML_LANG;
    $t_devtype = get_records_sql($db, "SELECT id, $lang_column FROM device_types ORDER BY $lang_column");
    
    foreach ($t_devtype as $row) {
        print_select_item(htmlspecialchars($row[$lang_column]), $row['id'], $devtype_value);
    }
    echo "</select>\n";
}

function get_group_link($db, $group_id, $class = '')
{
    if ($group_id >0) {
        $page = "/admin/filters/editgroup.php?id=".$group_id;
        return create_url(get_group($db , $group_id), $page, $class);
        }
    return get_group($db , $group_id);
}

function get_group($db, $group_value)
{
    if (!isset($group_value)) {
        return '';
    }
    
    $group = get_record_sql($db, "SELECT group_name FROM group_list WHERE id = ?", [(int)$group_value]);
    if (!empty($group) && isset($group['group_name'])) {
        return $group['group_name'];
    }
    return '';
}

function get_devtype_name($db, $device_type_id)
{
    if (!isset($device_type_id)) {
        return '';
    }
    
    $lang_column = 'name_' . HTML_LANG;
    $type = get_record_sql($db, "SELECT $lang_column FROM device_types WHERE id = ?", [(int)$device_type_id]);
    if (!empty($type) && isset($type[$lang_column])) {
        return $type[$lang_column];
    }
    return '';
}

function get_l3_interfaces($db, $device_id)
{
    $wan = '';
    $lan = '';
    
    $t_l3int = get_records_sql($db, 
        "SELECT name, interface_type FROM device_l3_interfaces WHERE device_id = ? ORDER BY name", 
        [(int)$device_id]
    );
    
    if (empty($t_l3int)) { 
        return ''; 
    }
    
    foreach ($t_l3int as $row) {
        // Экранируем имя интерфейса для защиты от XSS при выводе
        $name = htmlspecialchars($row['name']);
        
        if ($row['interface_type'] == 0) {
            $lan .= " " . $name;
        }
        if ($row['interface_type'] == 1) {
            $wan .= " " . $name;
        }
    }
    
    $wan = trim($wan);
    $lan = trim($lan);
    $result = '';
    
    if (!empty($wan)) {
        $result .= ' WAN: ' . $wan . '<br>';
    }
    if (!empty($lan)) {
        $result .= ' LAN: ' . $lan;
    }
    
    return trim($result);
}

function get_wan_interfaces($db, $device_id)
{
    $device_id = (int)$device_id;
    
    // Получаем WAN-интерфейсы
    $t_l3int = get_records_sql($db, 
        "SELECT id, name, snmpin FROM device_l3_interfaces 
         WHERE device_id = ? AND interface_type = 1 
         ORDER BY name", 
        [$device_id]
    );
    
    // Обрабатываем каждый интерфейс
    foreach ($t_l3int as &$row) {
        $row['description'] = '';
        
        if (empty($row['snmpin'])) {
            continue;
        }
        
        // Получаем описание порта
        $conn = get_record_sql($db, 
            "SELECT description FROM device_ports 
             WHERE device_id = ? AND snmp_index = ?", 
            [$device_id, $row['snmpin']]
        );
        
        // Проверяем, есть ли комментарий в результатах запроса
        if (!empty($conn) && !empty($conn['description'])) {
            $row['description'] = htmlspecialchars($conn['description']);
        }
    }
    unset($row);
    
    return $t_l3int;
}

function get_gw_subnets($db, $device_id)
{
    $gw_subnets = get_records_sql($db, 
        'SELECT gateway_subnets.*, subnets.subnet, subnets.description 
         FROM gateway_subnets 
         LEFT JOIN subnets ON gateway_subnets.subnet_id = subnets.id 
         WHERE gateway_subnets.device_id = ? 
         ORDER BY subnets.subnet ASC', 
        [(int)$device_id]
    );
    
    if (empty($gw_subnets)) { 
        return ''; 
    }
    
    $result = '';
    foreach ($gw_subnets as $row) {
        if (!empty($row['subnet'])) {
            $result .= ' ' . htmlspecialchars($row['subnet']) . '<br>';
        }
    }
    
    return trim($result);
}

function print_queue_select($db, $queue_name, $queue_value, $disabled = 0)
{
    $disabled_attr = $disabled ? 'disabled' : '';
    echo "<select id=\"" . htmlspecialchars($queue_name) . "\" name=\"" . htmlspecialchars($queue_name) . "\" {$disabled_attr}>\n";
    $t_queue = get_records_sql($db, "SELECT id, queue_name FROM queue_list ORDER BY queue_name");
    
    foreach ($t_queue as $row) {
        print_select_item(htmlspecialchars($row['queue_name']), $row['id'], $queue_value);
    }
    echo "</select>\n";
}

function get_queue($db, $queue_value)
{   
    if (!isset($queue_value)) {
        return '';
    }
    
    $queue = get_record_sql($db, "SELECT queue_name FROM queue_list WHERE id = ?", [(int)$queue_value]);
    if (!empty($queue) && isset($queue['queue_name'])) {
        return $queue['queue_name'];
    }
    return '';
}

function print_qa_l3int_select($qa_name, $qa_value = 0)
{
    print "<select id=\"$qa_name\" name=\"$qa_name\">\n";
    print_select_item(WEB_select_item_lan, 0, $qa_value);
    print_select_item(WEB_select_item_wan, 1, $qa_value);
    print "</select>\n";
}

function print_qa_rule_select($qa_name, $qa_value = 1)
{
    print "<select id=\"$qa_name\" name=\"$qa_name\">\n";
    print_select_item('Subnet', 1, $qa_value);
    print_select_item('Mac', 2, $qa_value);
    print_select_item('Hostname', 3, $qa_value);
    print "</select>\n";
}

function print_snmp_auth_proto_select($qa_name, $qa_value = 'sha512')
{
    print "<select id=\"$qa_name\" name=\"$qa_name\">\n";
    print_select_item('sha512', 'sha512', $qa_value);
    print_select_item('sha256', 'sha256', $qa_value);
    print_select_item('sha', 'sha', $qa_value);
    print_select_item('md5', 'md5', $qa_value);
    print "</select>\n";
}

function print_snmp_priv_proto_select($qa_name, $qa_value = 'aes128')
{
    print "<select id=\"$qa_name\" name=\"$qa_name\">\n";
    print_select_item('aes128', 'aes128', $qa_value);
    print_select_item('aes', 'aes', $qa_value);
    print_select_item('des', 'des', $qa_value);
    print "</select>\n";
}

function print_qa_select($qa_name, $qa_value = 0, $disabled = 0)
{
    $disabled_attr = $disabled ? 'disabled' : '';
    print "<select name=\"$qa_name\" id=\"$qa_name\" {$disabled_attr}>\n";
    if (empty($qa_value)) {
        $qa_value = 0;
    } else {
        $qa_value = $qa_value * 1;
    }
    print_select_item(WEB_select_item_yes, 1, $qa_value);
    print_select_item(WEB_select_item_no, 0, $qa_value);
    print "</select>\n";
}

function print_list_select($qa_name, $qa_value, $list)
{
    print "<select id=\"$qa_name\" name=\"$qa_name\">\n";
    if (empty($qa_value)) {
        $qa_value = '';
    }
    for ($i = 0; $i < count($list); ++$i) {
        print_select_item($list[$i], $list[$i], $qa_value);
    }
    print "</select>\n";
}

function print_qa_select_ext($qa_name, $qa_value = 0, $readonly = 1)
{
    $state = '';
    if ($readonly) {
        $state = 'disabled=true';
    }
    print "<select id=\"$qa_name\" name=\"$qa_name\">\n";
    print_select_item_ext(WEB_select_item_yes, 1, $qa_value, $readonly);
    print_select_item_ext(WEB_select_item_no, 0, $qa_value, $readonly);
    print "</select>\n";
}

function print_td_yes_no($qa_value = 0, $text = FALSE)
{
    $cl = 'down';
    if ($qa_value == 1) { $cl = 'up'; }
//    $cl = 'data';
    if ($text) { 
        print "<td class=\"$cl\">";
        if ($qa_value == 1) { print WEB_select_item_yes; } else { print WEB_select_item_no; }
        print "</td>\n";
        } else { print_td_qa($qa_value,FALSE,$cl); }
}

function print_yes_no($qa_value = 0, $yes_style = 'data', $no_style='data')
{
    if ($qa_value) { $cl = $yes_style; } else { $cl = $no_style; }
    print "<td class=\"$cl\">";
    if ($qa_value == 1) {
        print WEB_select_item_yes;
    } else {
        print WEB_select_item_no;
    }
    print "</td>\n";
}

function print_control_proto_select($qa_name, $qa_value = -1)
{
    print "<select name=\"$qa_name\">\n";
    print_select_item('Disabled', -1, $qa_value);
    print_select_item('Ssh', 0, $qa_value);
    print_select_item('Telnet', 1, $qa_value);
    //   print_select_item('Mikrotik rest api', 2, $qa_value);
    print "</select>\n";
}

function print_snmp_select($qa_name, $qa_value = 0)
{
    print "<select id=\"$qa_name\" name=\"$qa_name\">\n";
    print_select_item('Disabled', 0, $qa_value);
    print_select_item('v1', 1, $qa_value);
    print_select_item('v2', 2, $qa_value);
    print_select_item('v3', 3, $qa_value);
    print "</select>\n";
}

function print_dhcp_select($qa_name, $qa_value = 0)
{
    print "<select id=\"$qa_name\" name=\"$qa_name\">\n";
    if (!isset($qa_value) or strlen($qa_value) == 0) {
        $qa_value = 'all';
    }
    print_select_item(WEB_select_item_events, 'all', $qa_value);
    print_select_item(WEB_select_item_lease, 'add', $qa_value);
    print_select_item(WEB_select_item_lease_refresh, 'old', $qa_value);
    print_select_item(WEB_select_item_lease_free, 'del', $qa_value);
    print "</select>\n";
}

function print_nagios_handler_select($db, $qa_name, $current = '')
{   
    // the event handler belongs to the device, it is a host of the monitoring system
    $nagios_handler = get_records_sql($db, 
        "SELECT DISTINCT nagios_handler FROM devices 
         WHERE nagios_handler IS NOT NULL AND nagios_handler != '' AND deleted = 0"
    );
    
    $known = [];
    foreach ($nagios_handler as $handler) {
        $known[$handler['nagios_handler']] = 1;
    }

    // the handler of the device itself must stay in the list, it can be the only one
    $current = trim((string)$current);
    if ($current !== '') {
        $known[$current] = 1;
    }
    
    if (!empty($known)) {
        echo "<select name=\"" . htmlspecialchars($qa_name) . "\">\n";
        print_select_item(WEB_select_item_no, '', $current);
        
        foreach (array_keys($known) as $value) {
            print_select_item(htmlspecialchars((string)$value), $value, $current);
        }
        echo "</select>\n";
    } else {
        echo "<input type=\"text\" name=\"" . htmlspecialchars($qa_name) . "\" value=\""
            . htmlspecialchars($current, ENT_QUOTES, 'UTF-8') . "\" size=\"10\" />\n";
    }
}

function print_dhcp_acl_list($db, $qa_name, $value = '', $disabled = 0)
{
    $disabled_attr = $disabled ? 'disabled' : '';

    $acl_values = [];
    $dhcp_acl = get_records_sql($db,
        "SELECT DISTINCT dhcp_acl FROM user_auth
         WHERE dhcp_acl IS NOT NULL AND dhcp_acl != '' AND deleted = 0"
    );

    // Всегда добавляем 'hotspot-free'
    $acl_values = ['hotspot-free'];

    if (!empty($dhcp_acl)) {
        foreach ($dhcp_acl as $acl) {
            $val = trim($acl['dhcp_acl']);
            if ($val !== '' && $val !== 'hotspot-free') {
                $acl_values[] = $val;
            }
        }
    }

    echo "<input list=\"dhcp_acl\" id=\"" . htmlspecialchars($qa_name) . "\" name=\"" . htmlspecialchars($qa_name) . "\" value=\"" . htmlspecialchars($value) . "\" {$disabled_attr}/>";
    echo "<datalist id=\"dhcp_acl\">";
    echo "<option value=\"\">";

    foreach ($acl_values as $acl) {
        echo "<option value=\"" . htmlspecialchars($acl) . "\">";
    }

    echo "</datalist>";
}

function print_dhcp_option_set_list($db, $qa_name, $value = '', $disabled = 0)
{
    $disabled_attr = $disabled ? 'disabled' : '';
    $option_values = [];
    $dhcp_option_sets = get_records_sql($db,
        "SELECT DISTINCT dhcp_option_set FROM user_auth
         WHERE dhcp_option_set IS NOT NULL AND dhcp_option_set != '' AND deleted = 0"
    );

    if (!empty($dhcp_option_sets)) {
        foreach ($dhcp_option_sets as $row) {
            $val = trim($row['dhcp_option_set']);
            if ($val !== '') {
                $option_values[] = $val;
            }
        }
    }

    echo "<input list=\"dhcp_option_set\" id=\"" . htmlspecialchars($qa_name) . "\" name=\"" . htmlspecialchars($qa_name) . "\" value=\"" . htmlspecialchars($value) . "\" {$disabled_attr}/>";
    echo "<datalist id=\"dhcp_option_set\">";
    echo "<option value=\"\">"; 

    foreach ($option_values as $opt) {
        echo "<option value=\"" . htmlspecialchars($opt) . "\">";
    }

    echo "</datalist>";
}

function print_enabled_select($qa_name, $qa_value)
{
    // Убедимся, что значение корректно
    if (!isset($qa_value) || $qa_value === '') {
        $qa_value = 0;
    } else {
        $qa_value = (int)$qa_value;
    }
    
    echo "<select id=\"" . htmlspecialchars($qa_name) . "\" name=\"" . htmlspecialchars($qa_name) . "\">\n";
    print_select_item('-', 0, $qa_value);
    print_select_item(WEB_select_item_disabled, 1, $qa_value);
    print_select_item(WEB_select_item_enabled, 2, $qa_value);
    echo "</select>\n";
}

function print_rule_target_select($qa_name, $qa_value)
{
    // Убедимся, что значение корректно
    if (!isset($qa_value) || $qa_value === '') {
        $qa_value = 0;
    } else {
        $qa_value = (int)$qa_value;
    }
    
    echo "<select id=\"" . htmlspecialchars($qa_name) . "\" name=\"" . htmlspecialchars($qa_name) . "\">\n";
    print_select_item('-', 0, $qa_value);
    print_select_item(WEB_rules_target_user, 1, $qa_value);
    print_select_item(WEB_rules_target_group, 2, $qa_value);
    echo "</select>\n";
}

function print_rule_type_select($qa_name, $qa_value)
{
    print "<select id=\"$qa_name\" name=\"$qa_name\">\n";
    if (!isset($qa_value) or strlen($qa_value) == 0) {
        $qa_value = 0;
    }
    print_select_item('-', 0, $qa_value);
    print_select_item(WEB_rules_type_subnet, 1, $qa_value);
    print_select_item(WEB_rules_type_mac, 2, $qa_value);
    print_select_item(WEB_rules_type_hostname, 3, $qa_value);
    print "</select>\n";
}

function print_yn_select($qa_name, $qa_value)
{
    print "<select id=\"$qa_name\" name=\"$qa_name\">\n";
    if (!isset($qa_value) or strlen($qa_value) == 0) {
        $qa_value = 0;
    }
    print_select_item('-', 0, $qa_value);
    print_select_item(WEB_select_item_yes, 1, $qa_value);
    print_select_item(WEB_select_item_no, 2, $qa_value);
    print "</select>\n";
}

function print_ip_type_select($qa_name, $qa_value)
{
    print "<select id=\"$qa_name\" name=\"$qa_name\">\n";
    if (!isset($qa_value) or strlen($qa_value) == 0) {
        $qa_value = 0;
    }
    print_select_item(WEB_select_item_every, 0, $qa_value);
    print_select_item(WEB_select_item_static, 1, $qa_value);
    print_select_item(WEB_select_item_dhcp, 2, $qa_value);
    print_select_item(WEB_select_item_suspicious, 3, $qa_value);
    print "</select>\n";
}

function print_vendor_select($db, $qa_name, $qa_value, $disabled = 0)
{
    $disabled_attr = $disabled ? 'disabled' : '';
    echo "<select id=\"" . htmlspecialchars($qa_name) . "\" name=\"" . htmlspecialchars($qa_name) . "\" style=\"width: 100%\" {$disabled_attr}>\n";
    $vendors = get_records_sql($db, "SELECT id, name FROM vendors ORDER BY name");
    print_select_item(WEB_select_item_all, 0, $qa_value);
    foreach ($vendors as $row) {
        print_select_item(htmlspecialchars($row['name']), $row['id'], $qa_value);
    }
    echo "</select>\n";
}

function print_vendor_set($db, $qa_name, $qa_value, $disabled = 0)
{
    $disabled_attr = $disabled ? 'disabled' : '';
    echo "<select id=\"" . htmlspecialchars($qa_name) . "\" name=\"" . htmlspecialchars($qa_name) . "\" style=\"width: 100%\" {$disabled_attr}>\n";
    $vendors = get_records_sql($db, "SELECT id, name FROM vendors ORDER BY name");
    foreach ($vendors as $row) {
        print_select_item(htmlspecialchars($row['name']), $row['id'], $qa_value);
    }
    echo "</select>\n";
}
    
function get_vendor_name($db, $v_id)
{   
    if (!isset($v_id)) {
        return '';
    }
    
    $vendor = get_record_sql($db, "SELECT name FROM vendors WHERE id = ?", [(int)$v_id]);
    if (!empty($vendor) && isset($vendor['name'])) {
        return $vendor['name'];
    }
    return '';
}

function get_qa($qa_value, $text = FALSE)
{
    if ($text) {
        if ($qa_value == 1) { return "Да"; }
        return "Нет";
        } else {
        if ($qa_value == 1) { return '<span class="qa yes">&#10003;</span>'; }
        return '<span class="qa no">&#10007;</span>';
        }
}

function get_yes($qa_value, $text = FALSE)
{
    if ($text) {
        if ($qa_value == 1) { return "Да"; }
        return "";
        } else {
        if ($qa_value == 1) { return '<span class="qa yes">&#10003;</span>'; }
        return "";
        }
}

function print_td_qa ($qa_value, $text = FALSE, $parent_class = '')
{
$cl = "data_green";
if (!$qa_value) { $cl = "data_red"; }
print "<td class=\"$parent_class $cl\" >" . get_qa($qa_value,$text) . "</td>";
}

function print_td_yes ($qa_value, $text = FALSE, $parent_class = '')
{
$cl = "data_green";
if (!$qa_value) { $cl = "data_red"; }
print "<td class=\"$parent_class $cl\" >" . get_yes($qa_value,$text) . "</td>";
}

function print_action_select($action_name, $action_value)
{
    print "<select id=\"$action_name\" name=\"$action_name\">\n";
    print_select_item(WEB_select_item_allow, 1, $action_value);
    print_select_item(WEB_select_item_forbidden, 0, $action_value);
    print "</select>\n";
}

function print_filter_select($db, $filter_name, $group_id)
{   
    echo "<select id=\"" . htmlspecialchars($filter_name) . "\" name=\"" . htmlspecialchars($filter_name) . "\" class=\"js-select-single\">\n";
    
    if (isset($group_id)) {
        $t_filters = get_records_sql($db,
            "SELECT id, name, description FROM filter_list 
             WHERE id NOT IN (SELECT filter_id FROM group_filters WHERE group_id = ?) 
             ORDER BY name",
            [(int)$group_id]
        );
    } else {
        $t_filters = get_records_sql($db, "SELECT id, name, description FROM filter_list ORDER BY name");
    }
    
    foreach ($t_filters as $row) {
        $display_row = $row['name'];
        if (!empty($row['description'])) { $display_row  = $display_row . ' - '. $row['description']; }
        print_select_item(htmlspecialchars($display_row), $row['id'], 0);
    }
    echo "</select>\n";
}
    
function get_filter($db, $filter_value)
{   
    if (!isset($filter_value)) {
        return '';
    }
    
    $filter = get_record_sql($db, "SELECT name FROM filter_list WHERE id = ?", [(int)$filter_value]);
    if (!empty($filter) && isset($filter['name'])) { 
        return $filter['name']; 
    }
    return '';
}

function get_login_link($db, $user_id, $class = '')
{
    $page = "/admin/users/edituser.php?id=".$user_id;
    return create_url(get_login($db , $user_id), $page, $class);
}

function get_login($db, $user_id)
{   
    if (!isset($user_id)) {
        return '';
    }
    
    $login = get_record_sql($db, "SELECT login FROM user_list WHERE id = ?", [(int)$user_id]);
    if (!empty($login) && isset($login['login'])) { 
        return $login['login']; 
    }
    return '';
}
    
function get_auth_count($db, $user_id)
{   
    if (!isset($user_id)) {
        return 0;
    }
    
    $count = get_record_sql($db, "SELECT COUNT(id) as cnt FROM user_auth WHERE user_id = ? AND deleted = 0", [(int)$user_id]);
    if (!empty($count) && isset($count['cnt'])) { 
        return (int)$count['cnt']; 
    }
    return 0;
}

function print_login_select($db, $login_name, $current_login)
{
    echo "<select id=\"" . htmlspecialchars($login_name) . "\" name=\"" . htmlspecialchars($login_name) . "\" class=\"js-select-single\">\n";
    $t_login = get_records_sql($db, "SELECT id, login FROM user_list WHERE deleted=0 ORDER BY login");
    print_select_item('None', 0, $current_login);
    
    foreach ($t_login as $row) {
        print_select_item(htmlspecialchars($row['login']), $row['id'], $current_login);
    }
    echo "</select>\n";
}

function compact_port_name($port)
{
    $result = $port;
    $result = preg_replace('/XGigabitEthernet/', 'X', $result);
    $result = preg_replace('/TenGigabitEthernet/', 'Te', $result);
    $result = preg_replace('/GigabitEthernet/', 'Gi', $result);
    return $result;
}

function print_device_port_select($db, $field_name, $device_id, $target_id)
{   
    echo "<select id=\"" . htmlspecialchars($field_name) . "\" name=\"" . htmlspecialchars($field_name) . "\" class=\"js-select-single\">\n";
    
    $device_id = (int)$device_id;
    $target_id = (int)$target_id;
    
    $dpSQL = "
    SELECT d.device_name,dp.port,dp.device_id,dp.id,dp.ifname
    FROM devices d
    JOIN device_ports dp
        ON dp.device_id = d.id
    WHERE d.deleted = 0
    AND (dp.device_id <> ? OR dp.id = ?)
    AND NOT EXISTS (
      SELECT 1
      FROM device_ports dp2
      WHERE dp2.target_port_id = dp.id
        AND dp2.target_port_id > 0
        AND dp2.target_port_id <> ?
    )
    ORDER BY d.device_name, dp.port;
    ";
    $t_device = get_records_sql($db,$dpSQL,[$device_id, $target_id, $target_id]);
    
    print_select_item('Empty', 0, $target_id);
    
    foreach ($t_device as $row) {
        $ifName = !empty($row['ifname']) ? $row['ifname'] : $row['port'];
        $display = htmlspecialchars($row['device_name']) . "[" . htmlspecialchars($row['port']) . "] - " . htmlspecialchars(compact_port_name($ifName));
        print_select_item($display, $row['id'], $target_id);
    }
    echo "</select>\n";
}
    
function print_device_select($db, $field_name, $device_id)
{   
    echo "<select id=\"" . htmlspecialchars($field_name) . "\" name=\"" . htmlspecialchars($field_name) . "\" class=\"js-select-single\">\n";
    
    $t_device = get_records_sql($db,
        "SELECT D.device_name, D.id 
         FROM devices AS D 
         WHERE D.deleted = 0 
         ORDER BY D.device_name ASC"
    );
    
    print_select_item(WEB_select_item_every, 0, $device_id);
    
    foreach ($t_device as $row) {
        print_select_item(htmlspecialchars($row['device_name']), $row['id'], $device_id);
    }
    echo "</select>\n";
}

function print_netdevice_select($db, $field_name, $device_id)
{
    echo "<select id=\"" . htmlspecialchars($field_name) . "\" name=\"" . htmlspecialchars($field_name) . "\" class=\"js-select-single\">\n";
    
    $t_device = get_records_sql($db,
        "SELECT D.device_name, D.id 
         FROM devices AS D 
         WHERE D.deleted = 0 AND D.device_type <= 2 
         ORDER BY D.device_name ASC"
    );
    
    print_select_item(WEB_select_item_every, 0, $device_id);
    
    foreach ($t_device as $row) {
        print_select_item(htmlspecialchars($row['device_name']), $row['id'], $device_id);
    }
    echo "</select>\n";
}

function print_vlan_select($db, $field_name, $vlan)
{
    echo "<select id=\"" . htmlspecialchars($field_name) . "\" name=\"" . htmlspecialchars($field_name) . "\" class=\"js-select-single\" style=\"width: 100px;\">\n";
    
    $v_device = get_records_sql($db, "SELECT DISTINCT vlan FROM device_ports ORDER BY vlan DESC");
    
    if (!isset($vlan) || empty($vlan)) {
        $vlan = 1;
    }
    
    print_select_item('1', 1, $vlan);
    
    foreach ($v_device as $row) {
        if ($row['vlan'] === '1') {
            continue;
        }
        // VLAN-ы обычно числовые, но на всякий случай экранируем
        $vlan_val = htmlspecialchars($row['vlan']);
        print_select_item($vlan_val, $vlan_val, $vlan);
    }
    echo "</select>\n";
}

function print_gateway_select($db, $field_name, $device_id)
{
    echo "<select id=\"" . htmlspecialchars($field_name) . "\" name=\"" . htmlspecialchars($field_name) . "\">\n";
    
    $t_device = get_records_sql($db,
        "SELECT D.device_name, D.id 
         FROM devices AS D 
         WHERE D.deleted = 0 AND D.device_type = 2 
         ORDER BY D.device_name ASC"
    );
    
    print_select_item(WEB_select_item_every, 0, $device_id);
    
    foreach ($t_device as $row) {
        print_select_item(htmlspecialchars($row['device_name']), $row['id'], $device_id);
    }
    echo "</select>\n";
}

function get_gateways($db)
{
    $t_device = get_records_sql($db,
        "SELECT D.device_name, D.id 
         FROM devices AS D 
         WHERE D.deleted = 0 AND D.device_type = 2 
         ORDER BY D.device_name ASC"
    );
    
    $result = [];
    foreach ($t_device as $row) {
        $result[$row['id']] = $row['device_name'];
    }
    return $result;
}

function print_device_port($db, $target_id)
{
    $t_device = get_records_sql($db,
        "SELECT D.device_name, DP.port, DP.device_id 
         FROM devices AS D, device_ports AS DP 
         WHERE D.id = DP.device_id AND DP.id = ? AND D.deleted = 0",
        [(int)$target_id]
    );
    
    foreach ($t_device as $row) {
        $device_name = htmlspecialchars($row['device_name']);
        $port = htmlspecialchars($row['port']);
        $device_id = (int)$row['device_id'];
        echo "<a href=\"/admin/devices/switchport.php?id={$device_id}\">{$device_name}[{$port}]</a>\n";
    }
}

function get_device_ips($db, $device_id)
{
    $switch = get_record($db, 'devices', 'id = ?', [(int)$device_id]);
    $result = [];
    
    if (!empty($switch['user_id'])) {
        $auth_ips = get_records($db, 'user_auth', 'deleted = 0 AND user_id = ?', [(int)$switch['user_id']]);
        foreach ($auth_ips as $value) {
            if (isset($value['ip'])) {
                $result[] = $value['ip'];
            }
        }
    } else {
        if (isset($switch['ip'])) {
            $result[] = $switch['ip'];
        }
    }
    
    return $result;
}

function get_device_id($db, $device_name)
{
    if (empty($device_name)) {
        return null;
    }
    
    $dev = get_record_sql($db, 
        "SELECT id FROM devices WHERE device_name = ? AND deleted = 0", 
        [$device_name]
    );
    
    if (empty($dev)) {
        return null;
    }
    return $dev["id"];
}

function get_device_link($db, $device_id, $class = '')
{
    $page = "/admin/devices/editdevice.php?id=".$device_id;
    return create_url(get_device_name($db , $device_id), $page, $class);
}

function get_device_name($db, $device_id)
{
    if (!isset($device_id)) {
        return null;
    }
    
    $dev = get_record_sql($db, 
        "SELECT device_name FROM devices WHERE id = ?", 
        [(int)$device_id]
    );
    
    if (empty($dev)) {
        return null;
    }
    return $dev["device_name"];
}

function get_auth_link($db, $auth_value, $with_descr = 0, $class = '')
{
    $page = "/admin/users/editauth.php?id=".$auth_value;
    return create_url(get_auth($db , $auth_value, $with_descr), $page, $class);
}

/**
 * Returns the display name for a user_auth record.
 *
 * The result is a plain text string intended for human output.
 * It is NOT HTML-escaped and NOT URL-safe.
 * Escape it with htmlspecialchars() at the output layer,
 * or pass through urlencode() when building a URL.
 *
 * @param  mixed     $db         Database connection
 * @param  int       $auth_id    user_auth record ID
 * @param  int       $with_descr One of AUTH_DISPLAY_* constants
 * @return string|null           Plain display name, or null if not found
 */

function get_auth($db, int $auth_id, int $with_descr = AUTH_DISPLAY_IP): ?string
{
    if ($auth_id <= 0) {
        return '';
    }

    $auth = get_record_sql($db,
        "SELECT U.login, A.ip, A.dns_name, A.description
         FROM user_list AS U, user_auth AS A
         WHERE A.user_id = U.id AND A.id = ?",
        [(int)$auth_id]
    );

    if (empty($auth)) {
        return '';
    }

    $ip    = $auth['ip']          ?? '';
    $login = $auth['login']       ?? '';
    $dns   = $auth['dns_name']    ?? '';
    $desc  = $auth['description'] ?? '';

    // Fallback to auth_id when IP is missing.
    $display_name = $ip !== '' ? $ip : 'auth_id: ' . $auth['id'];

    // Mode 0: IP only.
    if ($with_descr === AUTH_DISPLAY_IP) {
        return $display_name;
    }


    // Pick the secondary part: dns_name has priority over description.
    $suffix = '';
    if ($dns !== '') {
        $suffix = $dns;
    } elseif ($desc !== '') {
        $suffix = $desc;
    }

    if ($with_descr === AUTH_DISPLAY_LOGIN_AND_IP and !empty($login)) {
        return $login . ' [' .  $ip . ']';
    }

    // Nothing to add.
    if ($suffix === '') {
        return $display_name;
    }

    // Mode 1: secondary part only.
    if ($with_descr === AUTH_DISPLAY_DESCR_ONLY) {
        return $suffix;
    }

    // Mode 2: IP combined with dns_name or description.
    if ($dns !== '') {
        return $ip . ' [' . $dns . ']';
    }

    return $ip . ' (' . $desc . ')';
}

function get_auth_by_ip($db, $ip)
{
    if (empty($ip)) {
        return null;
    }
    
    $auth = get_record_sql($db, 
        "SELECT id FROM user_auth WHERE ip = ? AND deleted = 0", 
        [$ip]
    );
    
    if (empty($auth)) {
        return null;
    }
    return $auth["id"];
}

function print_auth_port($db, $port_id, $new_window = false)
{
    $t_auth = get_records_sql($db,
        "SELECT A.ip, A.ip_int, A.mac, A.id, A.dns_name, A.user_id 
         FROM user_auth AS A, connections AS C 
         WHERE C.port_id = ? AND A.id = C.auth_id AND A.deleted = 0 
         ORDER BY A.ip_int",
        [(int)$port_id]
    );
    
    foreach ($t_auth as $row) {
        // Определяем отображаемое имя
        $name = !empty($row['dns_name']) ? $row['dns_name'] : $row['ip'];
        
        // Формируем title
        $login = get_login($db, $row['user_id']);
        $title = htmlspecialchars($login) . " =>" . htmlspecialchars($row['ip']) . "[" . htmlspecialchars($row['mac']) . "]";
        if (!empty($row['dns_name'])) {
            $title .= " | " . htmlspecialchars($row['dns_name']);
        }
        
        // Экранируем данные для вывода
        $display_name = htmlspecialchars($name);
        $display_ip = htmlspecialchars($row['ip']);
        $auth_id = (int)$row['id'];
        
        if ($new_window) {
            $url = "/admin/users/editauth.php?id=" . $auth_id;
            echo "<a href=\"\" title=\"" . esc($title) . "\" onclick=\"" . esc(open_window_url($url)) . " return false;\">" . $display_name . " [" . $display_ip . "]</a><br>\n";
        } else {
            echo "<a href=\"/admin/users/editauth.php?id=" . $auth_id . "\" title=\"" . esc($title) . "\">" . $display_name . " [" . $display_ip . "]</a><br>\n";
        }
    }
}

function get_port_description($db, $port_id, $port_description = '')
{
    $t_auth = get_records_sql($db,
        "SELECT A.ip_int, A.description 
         FROM user_auth AS A, connections AS C 
         WHERE C.port_id = ? AND A.id = C.auth_id AND A.deleted = 0 
         ORDER BY A.ip_int",
        [(int)$port_id]
    );
    
    $description_found = false;
    $result = '';
    
    foreach ($t_auth as $row) {
        $desc = !empty($row['description']) ? $row['description'] : '';
        if (!empty($desc)) {
            $description_found = true;
        }
        $result .= $desc . '<br>';
    }
    
    if (!$description_found) {
        return $port_description;
    }
    
    if (!empty($port_description)) {
        $result .= '(' . $port_description . ')';
    }
    
    return $result;
}

function print_auth_simple($db, $auth_id)
{
    print get_auth_link($db, $auth_id, AUTH_DISPLAY_DESCR_ONLY);
}

function print_auth_detail($db, $auth_id)
{
    $auth = get_record($db, "user_auth", "id = ?", [(int)$auth_id]);
    
    if (empty($auth)) {
        return;
    }
    
    // Формируем отображаемое имя
    if (!empty($auth['dns_name'])) {
        $name = $auth['dns_name'];
        if (!empty($auth['description'])) {
            $name .= " (" . $auth['description'] . ")";
        }
    } else {
        $name = !empty($auth['description']) ? $auth['description'] : $auth['ip'];
    }
    
    if (!empty($name) && !empty($auth['ip'])) {
        $name .= " [" . $auth['ip'] . "]";
    }
    
    // Добавляем информацию о последнем обнаружении
    if (!empty($auth['last_found'])) {
        $name .= " last: [" . $auth['last_found'] . "] ";
    }
    
    // Добавляем статус удаления
    if ($auth['deleted'] == 1) {
        $name .= ' <span class="bad">DELETED!!!</span>';
    }
    
    $display_name = htmlspecialchars($name);
    $safe_auth_id = (int)$auth_id;
    
    echo "<a href=\"/admin/users/editauth.php?id={$safe_auth_id}\">{$display_name}</a><br>\n";
}

function get_connection($db, $auth_id)
{
    $t_device = get_record_sql($db,
        "SELECT D.device_name, DP.port 
         FROM devices AS D, device_ports AS DP, connections AS C 
         WHERE D.deleted = 0 AND D.id = DP.device_id AND DP.id = C.port_id AND C.auth_id = ?",
        [(int)$auth_id]
    );
    
    if (!empty($t_device) && isset($t_device['device_name'])) {
        $device_name = expand_device_name($db, $t_device['device_name']);
        $port = $t_device['port'];
        return $device_name . "[" . $port . "]";
    }
    return '';
}

function get_connection_string($db, $auth_id)
{
    $t_device = get_record_sql($db,
        "SELECT D.device_name, DP.port 
         FROM devices AS D, device_ports AS DP, connections AS C 
         WHERE D.deleted = 0 AND D.id = DP.device_id AND DP.id = C.port_id AND C.auth_id = ?",
        [(int)$auth_id]
    );
    
    if (!empty($t_device) && isset($t_device['device_name'])) {
        return $t_device['device_name'] . "[" . $t_device['port'] . "]";
    }
    return '';
}

function get_port($db, $port_id)
{
    $t_device = get_record_sql($db,
        "SELECT D.device_name, DP.port 
         FROM devices AS D, device_ports AS DP 
         WHERE D.deleted = 0 AND D.id = DP.device_id AND DP.id = ?",
        [(int)$port_id]
    );
    
    if (!empty($t_device) && isset($t_device['device_name'])) {
        $device_name = expand_device_name($db, $t_device['device_name']);
        return $device_name . "[" . $t_device['port'] . "]";
    }
    return '';
}

function print_option_select($db, $option_name)
{
    echo "<select id=\"" . htmlspecialchars($option_name) . "\" name=\"" . htmlspecialchars($option_name) . "\">\n";
    
    // Неуникальные опции
    $t_option = get_records_sql($db, 
        "SELECT id, option_name FROM config_options 
         WHERE uniq = 0 AND draft = 0 AND id != 68 
         ORDER BY option_name"
    );
    
    if (!empty($t_option)) {
        foreach ($t_option as $row) {
            echo "<option value=\"" . (int)$row['id'] . "\">" . htmlspecialchars($row['option_name']) . "</option>\n";
        }
    }
    
    // Уникальные опции (которые ещё не используются)
    $t_option = get_records_sql($db,
        "SELECT id, option_name FROM config_options 
         WHERE draft = 0 AND uniq = 1 AND id != 68 AND id NOT IN (SELECT option_id FROM config WHERE draft = 0) 
         ORDER BY option_name"
    );
    
    if (!empty($t_option)) {
        foreach ($t_option as $row) {
            echo "<option value=\"" . (int)$row['id'] . "\">" . htmlspecialchars($row['option_name']) . "</option>\n";
        }
    }
    
    echo "</select>\n";
}

// A name which the reverse dns of the net gave away is the text of another owner: the
// one who keeps the zone answers anything, and the answer is kept in the cache of the
// base and is read by the reports afterwards. Only the signs of a host name stay, the
// rest is cut off, so neither the cache nor the page can carry a mark of html further
function safe_host_name($name)
{
    $name = trim((string)$name);
    if ($name === '') {
        return '';
    }

    // the name of a host has no spaces, no quotes and no brackets of html
    $name = preg_replace('/[^\p{L}\p{N}._\-]/u', '', $name);
    if (!is_string($name) || $name === '') {
        return '';
    }

    // the dots and the dashes which lost their neighbours are cut off allso: the name
    // keeps the shape of what a resolver may answer at all
    $name = preg_replace('/\.{2,}/', '.', $name);
    $name = trim($name, '.-');
    if ($name === '') {
        return '';
    }

    // the whole name is cut to the border of the protocol first, and after that every
    // label of what is left keeps its own border of 63 signs
    $name = substr($name, 0, 253);
    $labels = [];
    foreach (explode('.', $name) as $label) {
        $label = substr($label, 0, 63);
        if ($label !== '') {
            $labels[] = $label;
        }
    }

    return implode('.', $labels);
}

function ResolveIP($db, $ip_int)
{
    $ip_name = "-";
    
    if (empty($ip_int)) {
        return $ip_name;
    }
    
    // Проверяем кэш
    $dns_cache = get_record_sql($db, "SELECT dns FROM dns_cache WHERE ip = ?", [(int)$ip_int]);
    
    if (empty($dns_cache) || empty($dns_cache['dns'])) {
        $ip_str = long2ip((int)$ip_int);
        $ip_name = safe_host_name(gethostbyaddr($ip_str));
        
        // Проверяем результат разрешения
        if (empty($ip_name) || $ip_name == $ip_str) {
            $ip_name = "-";
        }
        
        // Сохраняем в кэш
        run_sql($db, "INSERT INTO dns_cache(dns, ip) VALUES(?, ?)", [$ip_name, (int)$ip_int]);
    } else {
        // the rows which the base kept before the check was here are cleaned as they
        // are read: the cache lives a day, and a report must not print what it found
        $ip_name = safe_host_name($dns_cache['dns']);
        if ($ip_name === '') {
            $ip_name = "-";
        }
    }
    
    return $ip_name;
}

function clean_dns_cache($db)
{   
    $date = time() - 86400; // 24 часа назад
    $clean_date = date('Y-m-d H:i:s', $date);
    run_sql($db, "DELETE FROM dns_cache WHERE ts <= ?", [$clean_date]);

    // the rows which the base kept before the resolver began to check its answer are
    // cleaned as the cache is cleaned: a name which is not a name of a host can not be
    // read by the reports, and the cache of a day is long enough for the rows of the
    // oldest writes to disappear by themselves. the rows are fetched after the DELETE
    // above, so only the "live" cache (the last 24 hours) is scanned; the candidates
    // are filtered here in PHP (any sign beyond the borders of an ascii name), and the
    // decision is taken by the same sanitizer which reads the cache for the pages
    $rows = get_records_sql($db,
        "SELECT id, dns FROM dns_cache WHERE dns IS NOT NULL");
    if (empty($rows)) {
        return;
    }

    $fixed = 0;
    foreach ($rows as $row) {
        if (!preg_match('/[^\p{L}\p{N}._-]/u', $row['dns'])) {
            continue;
        }

        $clean = safe_host_name($row['dns']);
        if ($clean === $row['dns']) {
            continue;
        }
        if ($clean === '') {
            delete_record($db, 'dns_cache', 'id = ?', [(int)$row['id']]);
        } else {
            update_record($db, 'dns_cache', 'id = ?', ['dns' => $clean], [(int)$row['id']]);
        } 
        $fixed++;
    }
        
    if ($fixed > 0) {
        LOG_INFO($db, "DNS: " . $fixed . " row(s) of the cache were cleared of the signs which a host name can not hold");
    }
}

function clean_unreferensed_rules($db)
{
    run_sql($db, "DELETE FROM auth_rules WHERE user_id NOT IN (SELECT id FROM user_list)");
}

function FormatDateStr($format = 'Y-m-d H:i:s', $date_str)
{
    $date1 = GetDateTimeFromString($date_str);
    $result = $date1->format($format);
    return $result;
}

function GetDateTimeFromString($date_str)
{
    if (!is_a($date_str, 'DateTime')) {
        $t_date_str = urldecode($date_str);
        $t_date_str = preg_replace('/(\'|\")/', '', $t_date_str);
        $t_date_str = preg_replace('/T/', ' ', $t_date_str);
        $date1 = DateTime::createFromFormat('Y-m-d H:i:s', $t_date_str);
        if (!$date1) {
            $date1 = DateTime::createFromFormat('Y.m.d H:i:s', $t_date_str);
        }
        if (!$date1) {
            $date1 = DateTime::createFromFormat('Y/m/d H:i:s', $t_date_str);
        }
        if (!$date1) {
            $date1 = DateTime::createFromFormat('Y-m-d H:i', $t_date_str);
        }
        if (!$date1) {
            $date1 = DateTime::createFromFormat('Y.m.d H:i', $t_date_str);
        }
        if (!$date1) {
            $date1 = DateTime::createFromFormat('Y/m/d H:i', $t_date_str);
        }
        if (!$date1) {
            $date1 = DateTime::createFromFormat('Y-m-d|', $t_date_str);
        }
        if (!$date1) {
            $date1 = DateTime::createFromFormat('Y.m.d|', $t_date_str);
        }
        if (!$date1) {
            $date1 = DateTime::createFromFormat('Y/m/d|', $t_date_str);
        }
        if (!$date1) {
            $date1 = new DateTime;
            $date1->setTime(0, 0, 0, 1);
        }
    } else {
        return $date_str;
    }
    return $date1;
}

function GetNowTimeString()
{
    $now = new DateTimeImmutable('now');
    $result = $now->format('Y-m-d H:i:s');
    return $result;
}

function get_ip_subnet($db, $ip)
{
    if (empty($ip)) {
        return null;
    }
    
    $ip_aton = ip2long($ip);
    if ($ip_aton === false) {
        return null;
    }
    
    // Исправлено: добавлены скобки для правильного порядка операций
    $user_subnet = get_record_sql($db,
        "SELECT * FROM subnets 
         WHERE (hotspot = 1 OR office = 1) 
           AND ? >= ip_int_start 
           AND ? <= ip_int_stop",
        [$ip_aton, $ip_aton]
    );
    
    if (empty($user_subnet)) {
        return null;
    }
    return $user_subnet;
}

function find_mac_in_subnet($db, $ip, $mac)
{
    if (empty($ip) || empty($mac)) {
        return null;
    }
    
    $ip_subnet = get_ip_subnet($db, $ip);
    if (empty($ip_subnet)) {
        return null;
    }
    
    $t_auth = get_records_sql($db,
        "SELECT id, mac, user_id 
         FROM user_auth 
         WHERE ip_int >= ? 
           AND ip_int <= ? 
           AND mac = ? 
           AND deleted = 0 
         ORDER BY id",
        [$ip_subnet['ip_int_start'], $ip_subnet['ip_int_stop'], $mac]
    );
    
    if (empty($t_auth)) {
        return ['count' => 0, 'users_id' => []];
    }
    
    $result = ['count' => 0, 'users_id' => []];
    foreach ($t_auth as $row) {
        if (!empty($row['id'])) {
            $result['count']++;
            $result[$result['count']] = $row['id'];
            $result['users_id'][] = $row['user_id'];
        }
    }
    
    return $result;
}

function apply_auth_rule($db, $auth_record, $user_id)
{
    if (empty($auth_record)) {
        return null;
    }
    
    if (empty($user_id)) {
        return $auth_record;
    }
    
    $user_rec = get_record($db, 'user_list', "id = ?", [(int)$user_id]);
    if (empty($user_rec)) {
        return $auth_record;
    }
    
    // Set filter and status by user
    $auth_record['ou_id'] = $user_rec['ou_id'];
    $auth_record['user_id'] = $user_rec['id'];
    $auth_record['filter_group_id'] = $user_rec['filter_group_id'];
    $auth_record['queue_id'] = $user_rec['queue_id'];
    $auth_record['enabled'] = $user_rec['enabled'];
    $auth_record['changed'] = 1;
    
    // Maybe fill description?
    if (!empty($user_rec['description']) && empty($auth_record['description'])) {
        $auth_record['description'] = $user_rec['description'];
    }
    
    return $auth_record;
}

function fix_auth_rules($db)
{
    // Cleanup hotspot subnet rules
    $t_hotspot = get_records_sql($db, "SELECT id FROM ou WHERE default_users = 1 OR default_hotspot = 1");
    if (!empty($t_hotspot)) {
        foreach ($t_hotspot as $row) {
            delete_record($db, "auth_rules", "ou_id = ?", [(int)$row['id']]);
        }
    }
    
    $t_hotspot_subnets = get_records_sql($db, "SELECT subnet FROM subnets WHERE hotspot = 1");
    if (!empty($t_hotspot_subnets)) {
        foreach ($t_hotspot_subnets as $row) {
            delete_record($db, "auth_rules", "rule = ?", [$row['subnet']]);
        }
    }
}

#---------------------------------------------------------------------------------------------------------------

function new_user($db, $user_info)
{
    if (empty($user_info)) {
        return null;
    }
    
    // Формируем логин и ФИО
    if (!empty($user_info['mac'])) {
        $user['login'] = mac_dotted($user_info['mac']);
    } else {
        $user['login'] = $user_info['ip'] ?? '';
    }
    
    if (!empty($user_info['dhcp_hostname'])) {
        $user['description'] = ($user_info['ip'] ?? '') . '[' . $user_info['dhcp_hostname'] . ']';
    } else {
        $user['description'] = $user_info['ip'] ?? '';
    }
    
    // Проверяем существование логина и формируем уникальный
    $base_login = $user['login'];
    $login_count = get_count_records($db, "user_list", 
        "(login LIKE ?) OR (login = ?)", 
        [$base_login . '(%)', $base_login]
    );
    
    if (!empty($login_count) && $login_count > 0) {
        $user['login'] = $base_login . "(" . ($login_count + 1) . ")";
    }
    
    // Назначаем OU и наследуем настройки
    $user['ou_id'] = (int)($user_info['ou_id'] ?? 0);
    
    if ($user['ou_id'] > 0) {
        $ou_info = get_record_sql($db, "SELECT * FROM ou WHERE id = ?", [$user['ou_id']]);
        if (!empty($ou_info)) {
            $user['enabled'] = isset($ou_info['enabled']) ? (int)$ou_info['enabled'] : 0;
            $user['queue_id'] = isset($ou_info['queue_id']) ? (int)$ou_info['queue_id'] : 0;
            $user['filter_group_id'] = isset($ou_info['filter_group_id']) ? (int)$ou_info['filter_group_id'] : 0;
        } else {
            // Значения по умолчанию, если OU не найден
            $user['enabled'] = 0;
            $user['queue_id'] = 0;
            $user['filter_group_id'] = 0;
        }
    } else {
        // Значения по умолчанию при отсутствии OU
        $user['enabled'] = 0;
        $user['queue_id'] = 0;
        $user['filter_group_id'] = 0;
    }
    
    // Создаём пользователя
    $result = insert_record($db, "user_list", $user);
    
    // Создаём автоматическое правило по MAC (если включено)
    if (!empty($result)) {
        $auto_mac_rule = (int)get_option($db, 64);
        if ($auto_mac_rule && !empty($user_info['mac'])) {
            $auth_rule = [
                'user_id' => $result,
                'rule_type' => 2,
                'rule' => mac_dotted($user_info['mac'])
            ];
            insert_record($db, "auth_rules", $auth_rule);
        }
    }
    
    return $result;
}

function new_auth($db, $ip, $mac, $user_id)
{   
    if (empty($ip)) {
        return null;
    }
    
    $ip_aton = ip2long($ip);
    if ($ip_aton === false) {
        return null;
    }
    
    $msg = '';
    $user_id = (int)$user_id;
    
    // Проверяем существование пары IP-MAC
    if (!empty($mac)) {
        $dotted_mac = mac_dotted($mac);
        $auth_record = get_record_sql($db, 
            "SELECT * FROM user_auth WHERE ip_int = ? AND mac = ? AND deleted = 0", 
            [$ip_aton, $dotted_mac]
        );
        
        if (!empty($auth_record)) {
            LOG_WARNING($db, "Pair ip-mac already exists! Skip creating $ip [$mac] auth_id: " . $auth_record["id"]);
            return $auth_record['id'];
        }
    }
    
    // Настройки сохранения трафика
    $save_traf = (int)get_option($db, 23);
    $resurrection_id = null;
    
    // Ищем удалённую запись с теми же IP и MAC
    if (!empty($mac)) {
        $old_auth_id = get_id_record($db, 'user_auth', 
            "deleted = 1 AND ip_int = ? AND mac = ?", 
            [$ip_aton, $mac]
        );
    } else {
        $old_auth_id = get_id_record($db, 'user_auth', 
            "deleted = 1 AND ip_int = ? AND mac IS NULL", 
            [$ip_aton]
        );
    }
    
    if (!empty($old_auth_id)) {
        $resurrection_id = $old_auth_id;
        $msg .= "Recovered auth_id: $resurrection_id with ip: $ip and mac: $mac ";
        $auth = [
            'user_id' => $user_id,
            'deleted' => 0,
            'save_traf' => $save_traf
        ];
        update_record($db, "user_auth", "id = ?", $auth, [$resurrection_id]);
    } else {
        // Создаём новую запись
        $msg .= "Create new ip record \r\nip: $ip\r\nmac: $mac\r\n";
        $auth = [
            'deleted' => 0,
            'user_id' => $user_id,
            'ip' => $ip,
            'ip_int' => $ip_aton,
            'save_traf' => $save_traf
        ];
        
        if (!empty($mac)) {
            $auth['mac'] = $mac;
        }
        
        $resurrection_id = insert_record($db, "user_auth", $auth);
    }
    
    // Применяем правила и обновляем запись
    if (!empty($resurrection_id)) {
        $auth_final = apply_auth_rule($db, $auth, $user_id);
        update_record($db, "user_auth", "id = ?", $auth_final, [$resurrection_id]);
        
        if (!is_hotspot($db, $ip) && !empty($msg)) {
            LOG_WARNING($db, $msg);
        }
        if (is_hotspot($db, $ip) && !empty($msg)) {
            LOG_INFO($db, $msg);
        }
    }
    
    return $resurrection_id;
}

// the last deleted record of this address carries the old binding: the account the
// address belonged to when it was removed. the account itself must be the removed
// one, a permanent account is never removed at all, and a live login keeps his own
// rules, the binding of the record says nothing about them
function find_deleted_auth_user($db, $ip_aton, $mac)
{
    if (empty($ip_aton)) {
        return 0;
    }

    if (!empty($mac)) {
        $row = get_record_sql($db,
            "SELECT user_id FROM user_auth WHERE deleted = 1 AND ip_int = ? AND mac = ? AND user_id > 0 ORDER BY id DESC LIMIT 1",
            [$ip_aton, $mac]
        );
    } else {
        $row = get_record_sql($db,
            "SELECT user_id FROM user_auth WHERE deleted = 1 AND ip_int = ? AND user_id > 0 ORDER BY id DESC LIMIT 1",
            [$ip_aton]
        );
    }

    if (empty($row) || empty($row['user_id'])) {
        return 0;
    }

    $user = get_record_sql($db,
        "SELECT id FROM user_list WHERE id = ? AND deleted = 1 AND permanent = 0",
        [(int)$row['user_id']]
    );
    if (empty($user) || empty($user['id'])) {
        return 0;
    }

    return (int)$row['user_id'];
}

// the account comes back: deleted = 0, the organizational unit is the one the address
// belongs to now, the parameters of the access are reset to the defaults of that unit.
// the rules of the account are not restored: they were erased at the removal on purpose
function resurrect_user($db, $user_id, $ou_id = 0)
{
    $user_id = (int)$user_id;
    if ($user_id <= 0) {
        return 0;
    }

    $user = get_record_sql($db, "SELECT * FROM user_list WHERE id = ?", [$user_id]);
    if (empty($user)) {
        return 0;
    }

    // the unit of the ip is the one the rules of the request already answered for,
    // the own unit of the account is the fallback when the caller has no address
    $ou_id = (int)$ou_id;
    if ($ou_id <= 0) {
        $ou_id = (int)($user['ou_id'] ?? 0);
    }

    $update = [
        'deleted'     => 0,
        'ou_id'       => $ou_id,
        'blocked'     => 0,
        'day_quota'   => 0,
        'month_quota' => 0,
    ];

    $ou_info = $ou_id > 0 ? get_record_sql($db, "SELECT * FROM ou WHERE id = ?", [$ou_id]) : null;
    if (!empty($ou_info)) {
        $update['enabled']         = (int)$ou_info['enabled'];
        $update['queue_id']        = (int)$ou_info['queue_id'];
        $update['filter_group_id'] = (int)$ou_info['filter_group_id'];
    } else {
        $update['enabled']         = 0;
        $update['queue_id']        = 0;
        $update['filter_group_id'] = 0;
    }

    $ret = update_record($db, "user_list", "id = ?", $update, [$user_id]);

    $login = $user['login'] ?? '';
    LOG_INFO($db, "Resurrected user id: $user_id login: $login. Access parameters are reset to the defaults of ou_id: $ou_id");

    return $ret ? $user_id : 0;
}

// the full chain of the resurrection of a deleted address record, the same order the
// automatic writers keep: the rules of the live logins first, then the rules of the
// organizational units (the defaults of the unit which owns the ip), and only when no
// login is found by the rules the old binding of the record is read. the old rules of
// the account are never restored: they were erased at the removal on purpose
function resurrect_auth_record($db, $auth_id)
{
    $auth_id = (int)$auth_id;
    if ($auth_id <= 0) {
        return 0;
    }

    $record = get_record_sql($db, "SELECT * FROM user_auth WHERE id = ?", [$auth_id]);
    if (empty($record) || empty($record['deleted'])) {
        return 0;
    }

    $ip = $record['ip'] ?? '';
    $ip_aton = (int)($record['ip_int'] ?? 0);
    $mac = $record['mac'] ?? '';

    $new_user_info = get_new_user_id($db, $ip, $mac, $record['dhcp_hostname'] ?? '');
    $new_user_id = (int)($new_user_info['user_id'] ?? 0);

    if (empty($new_user_id)) {
        $old_user_id = find_deleted_auth_user($db, $ip_aton, $mac);
        if (!empty($old_user_id)) {
            $new_user_id = resurrect_user($db, $old_user_id, $new_user_info['ou_id'] ?? 0);
        }
    }

    if (empty($new_user_id)) {
        $new_user_id = new_user($db, $new_user_info);
    }

    if (empty($new_user_id)) {
        return 0;
    }

    // the parameters of the access come from the account, the record comes back alive
    $auth = [
        'deleted' => 0,
        'changed' => 1,
        'user_id' => (int)$new_user_id,
    ];
    $auth = apply_auth_rule($db, $auth, $new_user_id);

    // a record of a dynamic unit keeps its lifetime: a stale end_life would be erased
    // by the next cleanup pass at once
    $user_rec = get_record_sql($db, "SELECT * FROM user_list WHERE id = ?", [(int)$new_user_id]);
    if (!empty($user_rec) && !empty($user_rec['ou_id'])) {
        $ou_info = get_record_sql($db, "SELECT * FROM ou WHERE id = ?", [(int)$user_rec['ou_id']]);
        if (!empty($ou_info) && !empty($ou_info['dynamic'])) {
            $life_duration = (float)($ou_info['life_duration'] ?? 24);
            $hours = (int)$life_duration;
            $minutes = (int)(($life_duration - $hours) * 60);
            $auth['dynamic'] = 1;

            // the lifetime is counted from the moment of the resurrection
            $end_life_dt = new DateTime('now');
            $end_life_dt->modify("+$hours hours $minutes minutes");
            $auth['end_life'] = $end_life_dt->format('Y-m-d H:i:s');
        }
    }

    $ret = update_record($db, "user_auth", "id = ?", $auth, [$auth_id]);
    if (empty($ret)) {
        return 0;
    }

    $msg = "Resurrected auth_id: $auth_id with ip: $ip mac: $mac. Bound to user_id: $new_user_id";
    LOG_WARNING($db, $msg, $auth_id);

    return $auth_id;
}

function resurrection_auth($db, $ip_record)
{
    if (empty($ip_record) || empty($ip_record['ip'])) {
        return null;
    }
    
    $ip = $ip_record['ip'];
    $mac = $ip_record['mac'] ?? '';
    $action = $ip_record['type'] ?? '';
    $dhcp_hostname = $ip_record['hostname'] ?? '';
    $hotspot_found = !empty($ip_record['hotspot']);
    $description = $ip_record['description'] ?? '';

    $ip_aton = ip2long($ip);
    if ($ip_aton === false) {
        return null;
    }
    
    // Проверяем существующую активную запись с теми же IP и MAC
    $auth_record = get_record_sql($db,
        "SELECT * FROM user_auth WHERE ip_int = ? AND mac = ? AND deleted = 0",
        [$ip_aton, $mac]
    );
    
    if (!empty($auth_record)) {
        $user_info = get_record_sql($db, 
            "SELECT * FROM user_list WHERE id = ?", 
            [(int)$auth_record['user_id']]
        );
        
        LOG_DEBUG($db, "external dhcp user " . ($user_info['login'] ?? '') . " [" . $ip . "] auth_id: " . $auth_record['id']);
        
        $auth_update = [];
        if (isset($dhcp_hostname) && !empty($dhcp_hostname)) {
            $auth_update['dhcp_hostname'] = $dhcp_hostname;
        }
        $auth_update['dhcp_action'] = $action;
        $auth_update['dhcp_time'] = GetNowTimeString();
        
        if ($action === 'add') {
            $auth_update['last_found'] = GetNowTimeString();
        }
        
        update_record($db, "user_auth", "id = ?", $auth_update, [$auth_record['id']]);
        return $auth_record['id'];
    }
    
    // Проверяем статическую подсеть
    $ip_subnet = get_ip_subnet($db, $ip);
    if (!empty($ip_subnet) && !empty($ip_subnet['static'])) {
        LOG_WARNING($db, "Unknown pair ip+mac in static subnet! ip: $ip mac: [" . mac_dotted($mac) . "]. Skip");
        return null;
    }
    
    $msg = '';
    
    // Ищем запись с тем же IP (возможно, другой MAC)
    $auth_record = get_record_sql($db,
        "SELECT * FROM user_auth WHERE ip_int = ? AND deleted = 0",
        [$ip_aton]
    );
    
    if (!empty($auth_record)) {
        if (empty($auth_record['mac'])) {
            // Обновляем пустой MAC
            $auth_update = [
                'mac' => mac_dotted($mac),
                'dhcp_action' => $action,
                'dhcp_time' => GetNowTimeString()
            ];
            
            if (!empty($dhcp_hostname)) {
                $auth_update['dhcp_hostname'] = $dhcp_hostname;
            }
            if ($action === 'add') {
                $auth_update['last_found'] = GetNowTimeString();
            }
            
            LOG_INFO($db, "for ip: $ip mac not found! Use empty record...");
            update_record($db, "user_auth", "id = ?", $auth_update, [$auth_record['id']]);
            return $auth_record['id'];
        } else {
            // MAC изменился - помечаем старую запись как удалённую
            if (!$hotspot_found) {
                LOG_WARNING($db, "for ip: $ip mac change detected! Old mac: [" . $auth_record['mac'] . "] New mac: [" . mac_dotted($mac) . "]. Disable old auth_id: " . $auth_record['id']);
            }
            update_record($db, "user_auth", "id = ?", ['changed' => 1, 'deleted' => 1], [$auth_record['id']]);
        }
    }
    
    // Создаём/находим пользователя
    // the chain of the assignment: the rules of the live logins answer first, then the
    // rules of the organizational units (the defaults of the unit which owns the ip),
    // and only when no login is found by the rules the old binding of the deleted
    // records of this address is read: the account comes back, its access parameters
    // are reset to the defaults of the unit the address belongs to now. the old rules
    // of the account are never restored: they were erased at the removal on purpose
    $new_user_info = get_new_user_id($db, $ip, $mac, $dhcp_hostname);
    $new_user_id = null;
    
    if (!empty($new_user_info['user_id'])) {
        $new_user_id = $new_user_info['user_id'];
    }
    if (empty($new_user_id)) {
        $old_user_id = find_deleted_auth_user($db, $ip_aton, $mac);
        if (!empty($old_user_id)) {
            $new_user_id = resurrect_user($db, $old_user_id, $new_user_info['ou_id'] ?? 0);
        }
    }
    if (empty($new_user_id)) {
        $new_user_id = new_user($db, $new_user_info);
    }
    
    if (empty($new_user_id)) {
        return null;
    }
    
    $new_user_id = (int)$new_user_id;
    $save_traf = (int)get_option($db, 23);
    $resurrection_id = null;
    
    // Ищем удалённую запись с теми же IP и MAC для восстановления
    $auth_record = get_record_sql($db,
        "SELECT * FROM user_auth WHERE ip_int = ? AND mac = ?",
        [$ip_aton, $mac]
    );
    
    if (!empty($auth_record)) {
        // Восстанавливаем существующую запись
        $resurrection_id = $auth_record['id'];
        $msg .= "Recovered auth_id: $resurrection_id with ip: $ip and mac: $mac ";
        $auth = [
            'dhcp_action' => $action,
            'user_id' => $new_user_id,
            'deleted' => 0,
            'dhcp_time' => GetNowTimeString(),
            'save_traf' => $save_traf
        ];
        
	if (!empty($description)) { 
            $auth['description'] = $description;
	    }
        if (!empty($dhcp_hostname)) {
            $auth['dhcp_hostname'] = $dhcp_hostname;
        }
        if ($action === 'add') {
            $auth['last_found'] = GetNowTimeString();
        }
        
        update_record($db, "user_auth", "id = ?", $auth, [$resurrection_id]);
    } else {
        // Создаём новую запись
        $msg .= "Создаём новый ip-адрес \r\nip: $ip\r\nmac: $mac\r\n";
        $auth = [
            'deleted' => 0,
            'user_id' => $new_user_id,
            'ip' => $ip,
            'ip_int' => $ip_aton,
            'mac' => $mac,
            'dhcp_action' => $action,
            'dhcp_time' => GetNowTimeString(),
            'save_traf' => $save_traf
        ];

	if (!empty($description)) { 
            $auth['description'] = $description;
	    }

        if (!empty($dhcp_hostname)) {
            $auth['dhcp_hostname'] = $dhcp_hostname;
        }
        if ($action === 'add') {
            $auth['last_found'] = GetNowTimeString();
        }
        
        $resurrection_id = insert_record($db, "user_auth", $auth);
    }
    
    // Применяем правила авторизации
    if (!empty($resurrection_id)) {
        $auth_final = apply_auth_rule($db, $auth, $new_user_id);
        update_record($db, "user_auth", "id = ?", $auth_final, [$resurrection_id]);
        
        $msg .= "filter: " . ($auth_final['filter_group_id'] ?? '') . 
                "\r\n queue_id: " . ($auth_final['queue_id'] ?? '') . 
                "\r\n enabled: " . ($auth_final['enabled'] ?? '') . 
                "\r\nid: $resurrection_id";
        
        if (!$hotspot_found && !empty($msg)) {
            LOG_WARNING($db, $msg);
        }
        if ($hotspot_found && !empty($msg)) {
            LOG_INFO($db, $msg);
        }
    }
    
    return $resurrection_id;
}

function get_auth_by_mac($db, $mac)
{
    if (empty($mac)) {
        return ['auth' => 'Unknown', 'mac' => ''];
    }
    
    $mac_dotted = mac_dotted($mac);
    $t_login = get_record_sql($db,
        "SELECT U.id, U.login, A.id as auth_id, A.ip 
         FROM user_list AS U, user_auth AS A 
         WHERE A.user_id = U.id AND A.mac = ? AND A.deleted = 0 
         ORDER BY A.last_found DESC",
        [$mac_dotted]
    );
    
    if (!empty($t_login) && isset($t_login['id'])) {
        $user_id = (int)$t_login['id'];
        $auth_id = (int)$t_login['auth_id'];
        $login = htmlspecialchars($t_login['login']);
        $ip = htmlspecialchars($t_login['ip']);
        $result['auth'] = '<a href="/admin/users/edituser.php?id=' . $user_id . '">' . $login . '</a> / ip: <a href="/admin/users/editauth.php?id=' . $auth_id . '">' . $ip . '</a>';
    } else {
        $result['auth'] = 'Unknown';
    }
    
    $result['mac'] = expand_mac($db, $mac_dotted);
    return $result;
}

function add_auth_rule($db, $rule, $type, $user_id)
{
    $user_id = (int)$user_id;
    $type = (int)$type;
    
    // Проверяем существование правила
    $auth_rules = get_record_sql($db,
        "SELECT * FROM auth_rules WHERE rule = ? AND rule_type = ?",
        [$rule, $type]
    );
    
    if (empty($auth_rules)) {
        // Создаём новое правило
        $new = [
            'user_id' => $user_id,
            'rule_type' => $type,
            'rule' => $rule
        ];
        $rule_id = insert_record($db, "auth_rules", $new);
        LOG_INFO($db, "Create auto rule for user_id: " . $user_id . " rule: " . $rule . " rule_type: " . $type);
    } else {
        if ($auth_rules['user_id'] !== $user_id) {
            LOG_WARNING($db, "Create auto rule for user_id: " . $user_id . " rule: " . $rule . " rule_type: " . $type . " failed! Already exists at user_id: " . $auth_rules['user_id']);
            $rule_id = 0;
        } else {
            $rule_id = $auth_rules['id'];
        }
    }
    return $rule_id;
}

function update_auth_rule($db, $new, $rule_id = 0)
{
    if (empty($new) || !isset($new['rule_type']) || !isset($new['rule'])) {
        return 0;
    }
    
    $rule_id = (int)$rule_id;
    $type = (int)$new['rule_type'];
    $rule = $new['rule'];
    
    // Проверяем существование другого правила с теми же параметрами
    $auth_rules = get_record_sql($db,
        "SELECT * FROM auth_rules WHERE rule = ? AND rule_type = ? AND id != ?",
        [$rule, $type, $rule_id]
    );
    
    if (empty($auth_rules)) {
        // Обновляем правило
        $updated_id = update_record($db, "auth_rules", "id = ?", $new, [$rule_id]);
        return $updated_id !== false ? $rule_id : 0;
    } else {
        // Правило уже существует у другого пользователя
        LOG_WARNING($db, "Update auto rule id: " . $rule_id . " rule: " . $rule . " rule_type: " . $type . " failed! Already exists at user_id: " . $auth_rules['user_id']);
        return 0;
    }
}

function LOG_INFO($db, $msg, $auth_id = 0)
{
    if (get_const('log_level') < L_INFO) {
        return;
    }
    write_log($db, $msg, L_INFO, $auth_id);
}

function LOG_ERROR($db, $msg, $auth_id = 0)
{
    if (get_const('log_level') < L_ERROR) {
        return;
    }
    email(L_ERROR,$msg);
    write_log($db, $msg, L_ERROR, $auth_id);
}

function LOG_VERBOSE($db, $msg, $auth_id = 0)
{
    if (get_const('log_level') < L_VERBOSE) {
        return;
    }
    write_log($db, $msg, L_VERBOSE, $auth_id);
}

function LOG_WARNING($db, $msg, $auth_id = 0)
{
    if (get_const('log_level') < L_WARNING) {
        return;
    }
    write_log($db, $msg, L_WARNING, $auth_id);
}

function LOG_DEBUG($db, $msg, $auth_id = 0)
{
    if (!empty(get_const('debug')) and get_const('debug')) {
        write_log($db, $msg, L_DEBUG, $auth_id);
    }
}

function truncateByWords($string, $length = 100)
{
    if (strlen($string) <= $length) {
        return $string;
    }
    $wrapped = wordwrap($string, $length);
    $shortened = substr($wrapped, 0, strpos($wrapped, "\n"));
    return $shortened;
}

function get_first_line($msg)
{
    if (empty($msg)) {
        return;
    }
    preg_match('/(.*)(\n|\<br\>)/', $msg, $matches);
    if (!empty($matches[1])) {
        return $matches[1];
    }
    return truncateByWords($msg, 80);
}

function email($level = L_WARNING, $msg = '') {
    if (empty($msg)) { return; }

    // Получаем текущий IP
    $currentIp = null;
    if (!empty($_SESSION['ip'])) {
        $currentIp = filter_var($_SESSION['ip'], FILTER_VALIDATE_IP);
    }
    if (!$currentIp && function_exists('get_client_ip')) {
        $currentIp = filter_var(get_client_ip(), FILTER_VALIDATE_IP);
    }
    $currentIp = $currentIp ?: '127.0.0.1';

    // Получаем текущий логин
    $currentLogin = null;
    if (!empty($_SESSION['login'])) {
        $currentLogin = $_SESSION['login'];
    }
    if (!$currentLogin) {
        $currentLogin = getParam('login', null, null) ?: getParam('api_login', null, null);
    }
    $currentLogin = htmlspecialchars($currentLogin ?: 'http', ENT_QUOTES, 'UTF-8');

    // Обработка сообщения
    $subjectPrefix = ($level === L_WARNING) ? "WARN: " : "ERROR: ";
    $subject = mb_encode_mimeheader($subjectPrefix . get_first_line($msg) . "...", 'UTF-8', 'B', "\r\n");
    $messageType = ($level === L_WARNING) ? 'WARNING' : 'ERROR';
    // Формирование HTML-сообщения с экранированием
    $safeMsg = nl2br(htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'));
    $htmlMessage = "<html>
        <body>
            <h1>$messageType!</h1>
            <p>Manager: $currentLogin</p>
            <p>From: $currentIp</p>
            <div>$safeMsg</div>
        </body>
    </html>";
    // Заголовки письма
    $senderEmail = filter_var(get_const('sender_email'), FILTER_VALIDATE_EMAIL);
    if (!$senderEmail) {
        error_log("Invalid sender email address");
        return;
    }
    $boundary = md5(uniqid(time(), true));
    $headers = [
        'From' => $senderEmail,
        'Reply-To' => $senderEmail,
        'X-Mailer' => 'PHP',
        'MIME-Version' => '1.0',
        'Content-Type' => 'multipart/mixed; boundary=' . $boundary,
//        'Content-Transfer-Encoding' => 'base64'
    ];
    // Формирование тела письма
    $message = "--$boundary\r\n" .
               "Content-Type: text/html; charset=UTF-8\r\n" .
               "Content-Transfer-Encoding: base64\r\n\r\n" .
               chunk_split(base64_encode($htmlMessage)) . "\r\n" .
               "--$boundary--";
    // Отправка письма
    $adminEmail = filter_var(get_const('admin_email'), FILTER_VALIDATE_EMAIL);
    $additional_parameters = "-f ".$senderEmail;
    if ($adminEmail) {
        if (!mail($adminEmail, $subject, $message, $headers, $additional_parameters)) {
            error_log("Failed to send email to $adminEmail");
        }
    } else {
        error_log("Invalid admin email address");
    }
}

function write_log($db, $msg, $level = L_INFO, $auth_id = 0)
{
    if (!isset($msg)) { return; }

    // Получаем текущий IP
    $currentIp = null;
    if (!empty($_SESSION['ip'])) {
        $currentIp = filter_var($_SESSION['ip'], FILTER_VALIDATE_IP);
    }
    if (!$currentIp && function_exists('get_client_ip')) {
        $currentIp = filter_var(get_client_ip(), FILTER_VALIDATE_IP);
    }
    $currentIp = $currentIp ?: '127.0.0.1';

    // Получаем текущий логин
    $currentLogin = null;
    if (!empty($_SESSION['login'])) {
        $currentLogin = $_SESSION['login'];
    }
    if (!$currentLogin) {
        $currentLogin = getParam('login', null, null) ?: getParam('api_login', null, null);
    }
    $currentLogin = htmlspecialchars($currentLogin ?: 'http', ENT_QUOTES, 'UTF-8');

    // Для уровня L_DEBUG пишем в error_log
    if ($level === L_DEBUG) {
        error_log("DEBUG: " . $msg);
        return;
    }

    try {
        // Используем подготовленный запрос PDO напрямую
        $stmt = $db->prepare("INSERT INTO worklog(customer, message, level, auth_id, ip) 
                               VALUES (:customer, :message, :level, :auth_id, :ip)");
        
        $result = $stmt->execute([
            ':customer' => $currentLogin,
            ':message' => $msg,
            ':level' => $level,
            ':auth_id' => $auth_id,
            ':ip' => $currentIp
        ]);
        
        return $result;
        
    } catch (PDOException $e) {
        // В случае ошибки логируем в error_log, чтобы избежать рекурсии
        error_log("Error writing log to database: " . $e->getMessage());
        return false;
    }
}

function print_year_select($year_name, $year)
{
    print "<select id=\"$year_name\" name=\"$year_name\" >\n";
    for ($i = $year - 10; $i <= $year + 10; $i++) {
        print_select_item($i, $i, $year);
    }
    print "</select>\n";
}

function is_up($ip)
{
    if (!isset($ip) or strlen($ip) == 0) {
        return false;
    }
    exec(sprintf('ping -i .3 -c 1 -W 5 %s', escapeshellarg($ip)), $res, $rval);
    return $rval == 0;
}

function apply_device_lock($db, $device_id, $iteration = 0)
{   
    $iteration++;
    if ($iteration > 2) {
        return false;
    }
        
    // Извлекаем исходную временную метку (без UNIX_TIMESTAMP)
    $dev = get_record_sql($db, 
        'SELECT discovery_locked, locked_timestamp FROM devices WHERE id = ? AND discovery_locked > 0', 
        [(int)$device_id]
    );
    
    // Проверяем, есть ли запись и валидна ли временная метка
    if (empty($dev) || is_empty_datetime($dev['locked_timestamp'])) {
        LOG_DEBUG($db, "Snmp discovery lock not found. Set and discovery.");
        return set_lock_discovery($db, (int)$device_id);
    }
        
    // Преобразуем строку даты в Unix timestamp
    try {
        // Удаляем микросекунды (если есть, как в PostgreSQL)
        $ts_str = preg_replace('/\.\d+$/', '', $dev['locked_timestamp']);
        $dt = new DateTime($ts_str);
        $u_locked_timestamp = $dt->getTimestamp();
    } catch (Exception $e) {
        // Если парсинг не удался — считаем блокировку недействительной
        LOG_DEBUG($db, "Invalid lock timestamp format. Resetting lock.");
        return set_lock_discovery($db, (int)$device_id);
    }
        
    $now = time();
    $wait_time = ($u_locked_timestamp + SNMP_LOCK_TIMEOUT) - $now;
    
    LOG_DEBUG($db, "Check snmp lock for device id: " . $device_id . ". Lock timestamp: " . $u_locked_timestamp . ", now: " . $now);
    
    if ($wait_time <= 0) {
        LOG_DEBUG($db, "The lock is already expired. Set new lock.");
        return set_lock_discovery($db, (int)$device_id);
    }
        
    LOG_VERBOSE($db, "Snmp discovery lock for device id: $device_id found! Need wait " . $wait_time . " sec.");
    sleep($wait_time);
    LOG_VERBOSE($db, "Try set new lock and continue discovery for device id: " . $device_id);
    
    return apply_device_lock($db, (int)$device_id, $iteration);
}   

function set_lock_discovery($db, $device_id)
{   
    $new['discovery_locked'] = 1;
    $new['locked_timestamp'] = GetNowTimeString();
    if (update_record($db, 'devices', 'id = ?', $new, [(int)$device_id])) {
        return true;
    }
    return false;
}

function unset_lock_discovery($db, $device_id)
{
    $new['discovery_locked'] = 0;
    $new['locked_timestamp'] = GetNowTimeString();
    if (update_record($db, 'devices', 'id = ?', $new, [(int)$device_id])) {
        return true;
    }
    return false;
}

function set_port_for_group($db, $group_id, $place_id, $state)
{
    $group_id = (int)$group_id;
    $place_id = (int)$place_id;
    $state = (int)$state;
    
    // Получаем список авторизаций для группы
    $auth_list = get_records_sql($db,
        'SELECT user_auth.id, user_auth.user_id, user_auth.dns_name, user_auth.ip 
         FROM user_auth, user_list 
         WHERE user_auth.user_id = user_list.id 
           AND user_auth.deleted = 0 
           AND user_list.ou_id = ?',
        [$group_id]
    );
    
    LOG_VERBOSE($db, 'Mass port state change started!');
    
    // Обработка списка авторизаций
    foreach ($auth_list as $row) {
        $auth_id = (int)$row['id'];
        
        // Формируем фильтр по месту
        if ($place_id == 0) {
            $place_condition = '1=1';
            $place_params = [];
        } else {
            $place_condition = 'D.building_id = ?';
            $place_params = [$place_id];
        }
        
        // Получение информации об устройстве
        $devSQL = 'SELECT D.id, D.device_name, D.vendor_id, D.device_model, D.ip, 
                          DP.port, DP.snmp_index  
                   FROM devices AS D, device_ports AS DP, connections AS C 
                   WHERE ' . $place_condition . ' 
                         AND D.id = DP.device_id 
                         AND DP.id = C.port_id 
                         AND C.auth_id = ?';
        
        $params = array_merge($place_params, [$auth_id]);
        $dev_info = get_record_sql($db, $devSQL, $params);
        
        if (empty($dev_info)) { 
            continue; 
        }
        
        // Получение устройства
        $device = get_record($db, 'devices', "id = ?", [(int)$dev_info['id']]);
        $snmp = getSnmpAccess($device);
        
        // The event handler belongs to the device of the user, it is the host which
        // the monitoring system sees, the address only points to the port of the switch
        $user_device = get_user_device($db, (int)$row['user_id']);
        if ($user_device === null) {
            LOG_VERBOSE($db, 'No device of user ' . (int)$row['user_id'] . ', the handler of the port is not changed');
            continue;
        }

        if ($state == 1) {
            $mode = 'enable';
            update_record($db, 'devices',
                'id = ? AND nagios_handler = ?',
                ['nagios_handler' => 'restart-port'],
                [(int)$user_device['id'], 'manual-mode']
            );
        } else {
            $mode = 'disable';
            update_record($db, 'devices',
                'id = ? AND nagios_handler = ?',
                ['nagios_handler' => 'manual-mode'],
                [(int)$user_device['id'], 'restart-port']
            );
        }
        
        // Логирование
        LOG_INFO($db, "At device " . htmlspecialchars($dev_info['device_name']) . 
                      " [" . htmlspecialchars($dev_info['ip']) . "] " . 
                      $mode . " port " . htmlspecialchars($dev_info['port']) . 
                      " for auth_id: " . $auth_id . 
                      " (" . htmlspecialchars($row['ip']) . " [" . htmlspecialchars($row['dns_name']) . "])");
        
        // Установка состояния порта
        set_port_state($dev_info['vendor_id'], $dev_info['snmp_index'], 
                       $dev_info['ip'], $snmp, $state);
        
        // Установка состояния PoE
        set_port_poe_state($dev_info['vendor_id'], $dev_info['port'], 
                           $dev_info['snmp_index'], $dev_info['ip'], 
                           $snmp, $state);
    }
    
    LOG_VERBOSE($db, 'Mass port state change stopped.');
}

function get_mac_vendor($db, $mac)
{
    if (empty($mac)) { 
        return ''; 
    }
    
    $mac = mac_dotted($mac);
    $mac_prefixes = [
        $mac,           // полный MAC
        substr($mac, 0, 14), // OUI + 2 байта
        substr($mac, 0, 11), // OUI + 1 байт  
        substr($mac, 0, 8)   // только OUI
    ];
    
    $vendor = null;
    foreach ($mac_prefixes as $oui) {
        if (empty($oui)) continue;
        $vendor = get_record_sql($db, 'SELECT companyname,companyaddress FROM mac_vendors WHERE oui = ?', [$oui]);
        if (!empty($vendor)) { break; }
    }
    if (empty($vendor)) { return ''; }

    $address = $vendor['companyaddress'] ?? null;
    $name = $vendor['companyname'] ?? null;
    
    if (!empty($address)) {
        return $address;
    }
    return $name ?? '';
}

function strHexToBin($number)
{
    $result = '';
    for ($i = 0; $i < strlen($number); $i++) {
        $conv = base_convert($number[$i], 16, 2);
        $result .= str_pad($conv, 4, '0', STR_PAD_LEFT);
    }
    return $result;
}

function dec_to_hex($mac)
{
    if (!isset($mac)) {
        return;
    }
    $mac_array = explode('.', $mac);
    for ($i = 0; $i < count($mac_array); $i++) {
        $hex_i = dechex($mac_array[$i]);
        if (strlen($hex_i) == 1) {
            $hex_i = "0" . $hex_i;
        }
        $mac_array[$i] = $hex_i;
    }
    $hex_mac = implode(':', $mac_array);
    return $hex_mac;
}

function mac_simplify($mac)
{
    if (!isset($mac)) {
        return;
    }
    $mac = strtolower(trim($mac));
    $mac = preg_replace('/(\.|:|-)/', '', $mac);
    return $mac;
}

function mac_dotted($mac)
{
    if (!isset($mac)) {
        return;
    }
    $mac = mac_simplify($mac);
    $mac = preg_replace('/(\S{2})(\S{2})?(\S{2})?(\S{2})?(\S{2})?(\S{2})?/', '$1:$2:$3:$4:$5:$6', $mac);
    $mac = preg_replace('/\:+$/', '', $mac, 5);
    return $mac;
}

function unbind_ports($db, $device_id)
{
    $device_id = (int)$device_id;
    
    $target = get_records_sql($db, 
        "SELECT target_port_id, id FROM device_ports WHERE device_id = ?", 
        [$device_id]
    );
    
    foreach ($target as $row) {
        $port_id = (int)$row['id'];
        $target_port_id = (int)$row['target_port_id'];
        
        // Обнуляем ссылки на этот порт у других портов
        update_record($db, "device_ports", "target_port_id = ?", ['target_port_id' => 0], [$port_id]);
        
        // Обнуляем ссылку этого порта на другой порт
        update_record($db, "device_ports", "id = ?", ['target_port_id' => 0], [$port_id]);
    }
}

function bind_ports($db, $port_id, $target_id)
{
    $port_id = (int)$port_id;
    $target_id = (int)$target_id;
    
    // Отвязываем текущее соединение
    $new = ['target_port_id' => 0];
    $old_target = get_record_sql($db, 
        "SELECT target_port_id FROM device_ports WHERE id = ?", 
        [$port_id]
    );
    
    if (!empty($old_target) && !empty($old_target['target_port_id'])) {
        $old_target_id = (int)$old_target['target_port_id'];
        update_record($db, "device_ports", "id = ?", $new, [$old_target_id]);
    }
    
    // Обнуляем текущий порт
    update_record($db, "device_ports", "id = ?", $new, [$port_id]);
    
    // Создаём новое соединение
    if ($target_id > 0) {
        // Связываем port_id -> target_id
        update_record($db, "device_ports", "id = ?", ['target_port_id' => $target_id], [$port_id]);
        // Связываем target_id -> port_id
        update_record($db, "device_ports", "id = ?", ['target_port_id' => $port_id], [$target_id]);
    }
}

function expand_device_name($db, $name)
{
    if (empty($name)) {
        return '';
    }
    
    $device_id = get_device_id($db, $name);
    if (isset($device_id) && $device_id > 0) {
        $safe_name = htmlspecialchars($name);
        $safe_id = (int)$device_id;
        return '<a href="/admin/devices/editdevice.php?id=' . $safe_id . '">' . $safe_name . '</a>';
    }
    return $name;
}

function expand_mac($db, $mac, $vendor_names_map = null)
{
    if (empty($mac)) {
        return '';
    }

    $mac = mac_dotted($mac);

    if (is_array($vendor_names_map)) {
        $safe_vendor = mac_vendor_from_map($vendor_names_map, $mac);
    } else {
        $safe_vendor = get_mac_vendor($db, $mac);
    }

    $safe_mac = $mac;
    $safe_url_mac = urlencode($mac);
    if (!empty($safe_vendor)) {
        return '<a href="/admin/logs/mac.php?mac=' . $safe_url_mac . '"><p title="' . esc($safe_vendor) . '">' . $safe_mac . '</p></a>';
    } else {
        return '<a href="/admin/logs/mac.php?mac=' . $safe_url_mac . '">' . $safe_mac . '</a>';
    }
}


function expand_log_str($db, $msg)
{
    if (empty($msg)) {
        return '';
    }
    
#    $result = $msg;
    $result = htmlspecialchars($msg, ENT_QUOTES, 'UTF-8');
    
    // === Замена auth_id ===
    $auth_pattern = '/(auth_id:|auth|auth id:|auth id)\s+(\d+)/i';
    $result = preg_replace_callback($auth_pattern, function($matches) {
        $id = (int)$matches[2];
        $safe_id = htmlspecialchars($id, ENT_QUOTES, 'UTF-8');
        return '<a href="/admin/users/editauth.php?id=' . $id . '">auth_id:' . $safe_id . '</a>';
    }, $result);

    // === Замена user_id ===
    $user_pattern = '/(user_id:|user|user id:|user id)\s+(\d+)/i';
    $result = preg_replace_callback($user_pattern, function($matches) {
        $id = (int)$matches[2];
        $safe_id = htmlspecialchars($id, ENT_QUOTES, 'UTF-8');
        return '<a href="/admin/users/edituser.php?id=' . $id . '">user_id:' . $safe_id . '</a>';
    }, $result);

    // === Замена MAC-адресов в формате [1234567890ab] ===
    $mac_pattern1 = '/\s*\[(\w{12})\]\s*/i';
    $result = preg_replace_callback($mac_pattern1, function($matches) {
        $mac_raw = $matches[1];
        $mac_dotted = mac_dotted($mac_raw);
        $safe_mac = htmlspecialchars($mac_dotted, ENT_QUOTES, 'UTF-8');
        $url_mac = urlencode($mac_dotted);
        return ' <a href="/admin/logs/mac.php?mac=' . $url_mac . '">' . $safe_mac . '</a> ';
    }, $result);

    // === Замена MAC-адресов в формате "mac: xx:xx:xx:xx:xx:xx" ===
    $mac_pattern2 = '/\s*mac:\s+([\w:]{17})/i';
    $result = preg_replace_callback($mac_pattern2, function($matches) {
        $mac_raw = $matches[1];
        $mac_dotted = mac_dotted($mac_raw);
        $safe_mac = htmlspecialchars($mac_dotted, ENT_QUOTES, 'UTF-8');
        $url_mac = urlencode($mac_dotted);
        return ' mac: <a href="/admin/logs/mac.php?mac=' . $url_mac . '">' . $safe_mac . '</a> ';
    }, $result);

    // === Замена device name ===
    $device_pattern1 = '/at device\s+([\w.\-]+)/i';
    $result = preg_replace_callback($device_pattern1, function($matches) use ($db) {
        $device_name = $matches[1];
        $device_id = get_device_id($db, $device_name);
        if ($device_id && $device_id > 0) {
            $safe_name = htmlspecialchars($device_name, ENT_QUOTES, 'UTF-8');
            return 'at device <a href="/admin/devices/editdevice.php?id=' . (int)$device_id . '">' . $safe_name . '</a>';
        }
        return $matches[0];
    }, $result);

    // === Замена device_id ===
    $device_pattern2 = '/(device_id:|device id:|device id|device_id)\s+(\d+)/i';
    $result = preg_replace_callback($device_pattern2, function($matches) {
        $id = (int)$matches[2];
        $safe_id = htmlspecialchars($id, ENT_QUOTES, 'UTF-8');
        return 'device_id: <a href="/admin/devices/editdevice.php?id=' . $id . '">' . $safe_id . '</a>';
    }, $result);

    // === Замена IP-адресов ===
    $ip_pattern = '/\s*ip:\s+(\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3})\s*/i';
    $result = preg_replace_callback($ip_pattern, function($matches) use ($db) {
        $ip = $matches[1];
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            $auth_id = get_auth_by_ip($db, $ip);
            if ($auth_id && $auth_id > 0) {
                $safe_ip = htmlspecialchars($ip, ENT_QUOTES, 'UTF-8');
                return ' ip: <a href="/admin/users/editauth.php?id=' . (int)$auth_id . '">' . $safe_ip . '</a> ';
            }
        }
        return $matches[0];
    }, $result);

    return $result;
}

function is_auth_bind_changed($db, $id, $ip, $mac)
{
    $old_record = get_record_sql($db, 
        "SELECT ip, mac FROM user_auth WHERE id = ?", 
        [(int)$id]
    );
    
    if (empty($old_record) || empty($old_record["ip"]) || empty($old_record["mac"])) {
        return 0;
    }
    
    if ($old_record["ip"] !== $ip || $old_record["mac"] !== $mac) {
        LOG_VERBOSE($db, "Changed ip or mac for auth record!");
        return 1;
    }
    
    return 0;
}

function copy_auth($db, $id, $new_auth)
{
    $id = (int)$id;
    $old_record = get_record_sql($db, 
        "SELECT * FROM user_auth WHERE id = ?", 
        [$id]
    );
    
    if (empty($old_record)) {
        return null;
    }
    
    delete_record($db, "user_auth", "id = ?", [$id]);
    
    $new_auth["user_id"] = $old_record["user_id"];
    $new_auth["changed"] = 1;
    $new_auth["changed_time"] = GetNowTimeString();
    
    $new_id = insert_record($db, "user_auth", $new_auth);
    
    if (!empty($new_id)) {
        LOG_VERBOSE($db, "Old record with id: $id deleted. Created new auth record for new ip+mac id: $new_id!");
    }
    
    return $new_id;
}

function get_dns_name($db, $id)
{
    $auth_record = get_record_sql($db, 
        "SELECT dns_name FROM user_auth WHERE id = ?", 
        [(int)$id]
    );
    
    if (!empty($auth_record) && !empty($auth_record['dns_name'])) {
        return $auth_record['dns_name'];
    }
    
    return '';
}

function get_cacti_graph($host_ip, $port_index)
{
    // Проверка конфигурации Cacti
    if (empty(get_const('cacti_url'))) {
        return null;
    }
    
    if (empty(CACTI_DB_HOST) || empty(CACTI_DB_USER) || empty(CACTI_DB_PASS) || empty(CACTI_DB_NAME)) {
        return null;
    }
    
    // Установка соединения с БД Cacti
    $cacti_db_link = new_connection('mysql', CACTI_DB_HOST, CACTI_DB_USER, CACTI_DB_PASS, CACTI_DB_NAME);
    if (!$cacti_db_link) {
        return false;
    }
    
    // Поиск хоста по IP-адресу
    $cacti_host = get_record_sql($cacti_db_link, 
        "SELECT * FROM host WHERE hostname = ?", 
        [$host_ip]
    );
    
    if (empty($cacti_host) || empty($cacti_host["id"])) {
        return null;
    }
    
    $host_id = (int)$cacti_host["id"];
    $port_index = (string)$port_index; // SNMP index может быть строкой
    
    // Получение ID шаблонов графиков для трафика интерфейсов
    $traffic_templates = get_records_sql($cacti_db_link,
        "SELECT id FROM graph_templates WHERE name LIKE 'Interface - Traffic%'"
    );
    
    if (empty($traffic_templates)) {
        return null;
    }
    
    $template_ids = [];
    foreach ($traffic_templates as $template) {
        $template_ids[] = (int)$template['id'];
    }
    
    // Формирование условия IN для параметризованного запроса
    $placeholders = str_repeat('?,', count($template_ids) - 1) . '?';
    
    // Поиск графика по хосту, SNMP-индексу и шаблону
    $cacti_graph = get_record_sql($cacti_db_link,
        "SELECT * FROM graph_local 
         WHERE host_id = ? 
           AND snmp_index = ? 
           AND graph_template_id IN ($placeholders) 
         ORDER BY id ASC",
        array_merge([$host_id, $port_index], $template_ids)
    );
    
    if (empty($cacti_graph) || empty($cacti_graph["id"])) {
        return null;
    }
    
    $graph_id = (int)$cacti_graph["id"];
    $result = rtrim(get_const('cacti_url'), '/') . "/graph_image.php?local_graph_id=" . $graph_id;
    
    return $result;
}

function print_select_item($description, $value, $current)
{
    if ((string)$value === (string)$current) {
        print "<option value='" . $value . "' selected>$description</option>";
    } else {
        print "<option value='" . $value . "'>$description</option>";
    }
}

function print_select_simple($description, $value)
{
    print "<option value=$value>$description</option>";
}

function print_select_item_ext($description, $value, $current, $disabled)
{
    if ((string)$value === (string)$current) {
        print "<option value=$value selected>$description</option>";
    } else {
        if (!$disabled) {
            print "<option value=$value>$description</option>";
        } else {
            print "<option disabled value=$value>$description</option>";
        }
    }
}

function print_row_at_pages($name, $value)
{
    print "<select id='" . $name . "' name='" . $name . "'>\n";
    print_select_item(WEB_select_item_more, pow(10, 10), $value);
    print_select_item('25', 25, $value);
    print_select_item('50', 50, $value);
    print_select_item('100', 100, $value);
    print_select_item('200', 200, $value);
    print_select_item('500', 500, $value);
    print_select_item('1000', 1000, $value);
    print_select_item('2000', 2000, $value);
    print "</select>\n";
}

function print_navigation($base_url, $page, $displayed, $count_records, $total)
{
    if ($total <= 1) {
        echo "<div align=left class=records>";
        echo "| Total records: $count_records";
        echo "</div>";
        return;
    }

    // Копируем текущие GET-параметры
    $params = $_GET;

    // Убираем page, чтобы не дублировать
    unset($params['page']);

    // Формируем строку запроса без page
    $query_string = http_build_query($params);

    // Определяем разделитель
    $separator = parse_url($base_url, PHP_URL_QUERY) ? '&' : '?';
    if ($query_string) {
        $url_with_params = $base_url . $separator . $query_string;
    } else {
        $url_with_params = $base_url;
    }

    // Вспомогательная функция для генерации ссылки
    $make_link = function($p) use ($url_with_params, $separator) {
        $page_param = 'page=' . (int)$p;
        if (parse_url($url_with_params, PHP_URL_QUERY)) {
            return $url_with_params . '&' . $page_param;
        } else {
            return $url_with_params . '?' . $page_param;
        }
    };

    // Две назад
    $pagetwoleft = ($page - 2 > 0)
        ? "<a class='first_page_link' href='" . htmlspecialchars($make_link($page - 2)) . "'>" . ($page - 2) . "</a>  "
        : '';

    // Одна назад
    $pageoneleft = ($page - 1 > 0)
        ? "<a class='first_page_link' href='" . htmlspecialchars($make_link($page - 1)) . "'>" . ($page - 1) . "</a>  "
        : '';
    $pagetemp = ($page - 1 > 0) ? $page - 1 : null;

    // Две вперёд
    $pagetworight = ($page + 2 <= $total)
        ? "  <a class='first_page_link' href='" . htmlspecialchars($make_link($page + 2)) . "'>" . ($page + 2) . "</a>"
        : '';

    // Одна вперёд
    $pageoneright = ($page + 1 <= $total)
        ? "  <a class='first_page_link' href='" . htmlspecialchars($make_link($page + 1)) . "'>" . ($page + 1) . "</a>"
        : '';
    $pagetemp2 = ($page + 1 <= $total) ? $page + 1 : null;

    // В начало
    $pagerevp = '';
    if ($page != 1 && $pagetemp != 1 && $pagetemp != 2) {
        $pagerevp = "<a href='" . htmlspecialchars($make_link(1)) . "' class='first_page_link' title='В начало'><<</a> ";
    }

    // В конец
    $nextp = '';
    if ($page != $total && $pagetemp2 != ($total - 1) && $pagetemp2 != $total) {
        $nextp = " ...  <a href='" . htmlspecialchars($make_link($total)) . "' class='first_page_link'>$total</a>";
    }

    echo "<div align=left class=records>";
    echo $pagerevp . $pagetwoleft . $pageoneleft;
    echo '<span class="num_page_not_link"><b>' . (int)$page . '</b></span>';
    echo $pageoneright . $pagetworight . $nextp;
    echo " | Total records: " . (int)$count_records;
    echo "</div>";
}

function get_option($db, $option_id)
{
    // Валидация входного параметра
    if (!is_numeric($option_id) || $option_id <= 0) {
        return null;
    }
    
    $sql = "
        SELECT
            COALESCE(c.value, co.default_value) AS value,
            co.option_type
        FROM config_options co
        LEFT JOIN config c ON c.option_id = co.id
        WHERE co.id = ?
    ";
    $record = get_record_sql($db, $sql, [(int)$option_id]);
    
    if ($record && isset($record['value'])) {
        return $record['value'];
    }
    return null;
}

function is_option($db, $option_id)
{
    if (!is_numeric($option_id) || $option_id <= 0) {
        return false;
    }
    
    $option = get_record($db, "config", "option_id = ?", [(int)$option_id]);
    if (empty($option) || empty($option['value'])) {
        return false;
    }
    return true;
}

function set_option($db, $option_id, $value)
{
    if (!is_numeric($option_id) || $option_id <= 0) {
        return false;
    }
    
    $option = ['value' => $value];
    $result = update_record($db, 'config', "option_id = ?", $option, [(int)$option_id]);
    return $result !== false;
}

function is_subnet_aton($subnet, $ip)
{
    if (empty($subnet) || empty($ip)) {
        return false;
    }
    
    // Проверяем корректность IP-адреса
    if (!is_numeric($ip)) {
        return false;
    }
    
    $range = cidrToRange($subnet);
    if ($range === false) {
        return false;
    }
    
    $ip_start = ip2long($range[0]);
    $ip_end = ip2long($range[1]);
    
    if ($ip_start === false || $ip_end === false) {
        return false;
    }
    
    if ($ip >= $ip_start && $ip <= $ip_end) {
        return true;
    }
    return false;
}

function get_new_user_id($db, $ip, $mac, $hostname)
{
    $result = [
        'ip' => $ip,
        'mac' => !empty($mac) ? mac_dotted($mac) : '',
        'hostname' => $hostname,
        'user_id' => null,
        'ou_id' => null
    ];
    
    $ip_aton = ip2long($ip);
    if ($ip_aton === false) {
        // Некорректный IP - используем значения по умолчанию
        if (empty($result['ou_id'])) {
            $result['ou_id'] = get_const('default_user_ou_id');
        }
        return $result;
    }
    
    // Проверка hotspot
    if (is_hotspot($db, $ip)) {
        $result['ou_id'] = get_const('default_hotspot_ou_id');
        return $result;
    }
    
    // === Правила для пользователей ===
    // only the rules of the live logins answer the request: the rules of a removed
    // subscriber are erased at the removal itself, the check keeps a stale row of
    // the rules from binding a live address to a dead login
    
    // IP правила (rule_type = 1)
    if (!empty($ip)) {
        $t_rules = get_records_sql($db, 
            "SELECT * FROM auth_rules WHERE rule_type = 1 AND LENGTH(rule) > 0 AND user_id IS NOT NULL "
            . "AND user_id IN (SELECT id FROM user_list WHERE deleted = 0)"
        );
        foreach ($t_rules as $row) {
            if (!empty($row['rule']) && is_subnet_aton($row['rule'], $ip_aton)) {
                $result['user_id'] = (int)$row['user_id'];
                return $result;
            }
        }
    }

    // MAC правила (rule_type = 2)
    if (!empty($mac)) {
        $mac_simplified = mac_simplify($mac);
        $mac_rules = get_records_sql($db,
            "SELECT rule, user_id FROM auth_rules WHERE rule_type = 2 AND LENGTH(rule) > 0 AND user_id IS NOT NULL "
            . "AND user_id IN (SELECT id FROM user_list WHERE deleted = 0)"
        );
        foreach ($mac_rules as $row) {
            if (!empty($row['rule'])) {
                // Добавлен модификатор 'i' в конце для регистронезависимости
                $pattern = '/^' . preg_quote(mac_simplify($row['rule']), '/') . '/i';
                if (preg_match($pattern, $mac_simplified)) {
                    $result['user_id'] = (int)$row['user_id'];
                    return $result;
                }
            }
        }
    }
    
    // Hostname правила (rule_type = 3)
    if (!empty($hostname)) {
        $hostname_rules = get_records_sql($db,
            "SELECT rule, user_id FROM auth_rules WHERE rule_type = 3 AND LENGTH(rule) > 0 AND user_id IS NOT NULL "
            . "AND user_id IN (SELECT id FROM user_list WHERE deleted = 0)"
        );
        foreach ($hostname_rules as $row) {
            $rule = trim($row['rule']);
            if (empty($rule)) continue;

            // Проверяем, является ли правило уже оформленным регулярным выражением
            $first_char = $rule[0];
            $last_char = substr($rule, -1);
            $delimiters = ['/', '#', '~', '|'];
            
            $is_regex = in_array($first_char, $delimiters) && ($first_char === $last_char);

            if ($is_regex) {
                // Это уже регулярка. Добавляем модификатор 'i' (регистронезависимость)
                $final_pattern = $rule;
                if (strpos($final_pattern, 'i') === false) {
                    $final_pattern = substr($final_pattern, 0, -1) . 'i' . substr($final_pattern, -1);
                }
            } else {
                // Это простая строка. 
                $final_pattern = '/^' . preg_quote($rule, '/') . '/i';
            }

            // @ подавляет предупреждения, если регулярка в БД всё же синтаксически некорректна
            if (@preg_match($final_pattern, $hostname)) {
                $result['user_id'] = (int)$row['user_id'];
                return $result;
            }
        }
    }
    
    // === Правила для OU ===
    
    // IP правила для OU (rule_type = 1)
    if (!empty($ip)) {
        $t_rules = get_records_sql($db, 
            "SELECT * FROM auth_rules WHERE rule_type = 1 AND LENGTH(rule) > 0 AND ou_id IS NOT NULL"
        );
        foreach ($t_rules as $row) {
            if (!empty($row['rule']) && is_subnet_aton($row['rule'], $ip_aton)) {
                $result['ou_id'] = (int)$row['ou_id'];
                return $result;
            }
        }
    }

    // MAC правила (rule_type = 2)
    if (!empty($mac)) {
        $mac_simplified = mac_simplify($mac);
        $mac_rules = get_records_sql($db,
            "SELECT rule, ou_id FROM auth_rules WHERE rule_type = 2 AND LENGTH(rule) > 0 AND ou_id IS NOT NULL"
        );
        foreach ($mac_rules as $row) {
            if (!empty($row['rule'])) {
                // Добавлен модификатор 'i' в конце для регистронезависимости
                $pattern = '/^' . preg_quote(mac_simplify($row['rule']), '/') . '/i';
                if (preg_match($pattern, $mac_simplified)) {
                    $result['ou_id'] = (int)$row['ou_id'];
                    return $result;
                }
            }
        }
    }

    // Hostname правила для OU (rule_type = 3)
    if (!empty($hostname)) {
        $hostname_rules = get_records_sql($db,
            "SELECT rule, ou_id FROM auth_rules WHERE rule_type = 3 AND LENGTH(rule) > 0 AND ou_id IS NOT NULL"
        );
        foreach ($hostname_rules as $row) {
            $rule = trim($row['rule']);
            if (empty($rule)) continue;

            // Проверяем, является ли правило уже оформленным регулярным выражением
            $first_char = $rule[0];
            $last_char = substr($rule, -1);
            $delimiters = ['/', '#', '~', '|'];
            
            $is_regex = in_array($first_char, $delimiters) && ($first_char === $last_char);

            if ($is_regex) {
                // Это уже регулярка. Добавляем модификатор 'i' (регистронезависимость)
                $final_pattern = $rule;
                if (strpos($final_pattern, 'i') === false) {
                    $final_pattern = substr($final_pattern, 0, -1) . 'i' . substr($final_pattern, -1);
                }
            } else {
                // Это простая строка. 
                $final_pattern = '/^' . preg_quote($rule, '/') . '/i';
            }

            // @ подавляет предупреждения, если регулярка в БД всё же синтаксически некорректна
            if (@preg_match($final_pattern, $hostname)) {
                $result['ou_id'] = (int)$row['ou_id'];
                return $result;
            }
        }
    }
    
    // Значение по умолчанию
    if (empty($result['ou_id'])) {
        $result['ou_id'] = get_const('default_user_ou_id');
    }
    
    return $result;
}

function get_subnet_range($db, $subnet_id)
{
    if (empty($subnet_id)) {
        return null;
    }
    
    $t_option = get_record_sql($db, 
        "SELECT ip_int_start, ip_int_stop FROM subnets WHERE id = ?", 
        [(int)$subnet_id]
    );
    
    if (empty($t_option)) {
        return null;
    }
    
    return [
        'start' => isset($t_option['ip_int_start']) ? (int)$t_option['ip_int_start'] : 0,
        'stop' => isset($t_option['ip_int_stop']) ? (int)$t_option['ip_int_stop'] : 0
    ];
}

function int_between($value, $start, $end)
{
    return in_array($value, range($start, $end));
}

function is_hotspot($db, $ip)
{   
    if (empty($ip)) {
        return false;
    }
    
    $ip_aton = ip2long($ip);
    if ($ip_aton === false) {
        LOG_DEBUG($db, "Invalid IP address: $ip");
        return false;
    }
    
    LOG_DEBUG($db, "Check hotspot network for ip: $ip");
    $t_option = get_records_sql($db, "SELECT subnet, ip_int_start, ip_int_stop FROM subnets WHERE hotspot = 1");
    
    foreach ($t_option as $row) {
        if ($ip_aton >= (int)$row['ip_int_start'] && $ip_aton <= (int)$row['ip_int_stop']) {
            LOG_DEBUG($db, "ip: $ip [$ip_aton] found in hotspot network " . $row['subnet'] . ": [" . $row['ip_int_start'] . ".." . $row['ip_int_stop'] . "]");
            return true;
        }
    }
    
    LOG_DEBUG($db, "ip $ip not found in hotspot network!");
    return false;
}

function is_office($db, $ip)
{   
    if (empty($ip)) {
        return false;
    }
    
    $ip_aton = ip2long($ip);
    if ($ip_aton === false) {
        LOG_DEBUG($db, "Invalid IP address: $ip");
        return false;
    }
    
    LOG_DEBUG($db, "Check office network for ip: $ip");
    $t_option = get_records_sql($db, "SELECT subnet, ip_int_start, ip_int_stop FROM subnets WHERE office = 1");
    
    foreach ($t_option as $row) {
        if ($ip_aton >= (int)$row['ip_int_start'] && $ip_aton <= (int)$row['ip_int_stop']) {
            LOG_DEBUG($db, "ip: $ip [$ip_aton] found in office network " . $row['subnet'] . ": [" . $row['ip_int_start'] . ".." . $row['ip_int_stop'] . "]");
            return true;
        }
    }
    
    LOG_DEBUG($db, "ip $ip not found in office network!");
    return false;
}

function get_office_subnet($db, $ip)
{   
    if (empty($ip)) {
        return null;
    }
    
    $ip_aton = ip2long($ip);
    if ($ip_aton === false) {
        LOG_DEBUG($db, "Invalid IP address: $ip");
        return null;
    }
    
    LOG_DEBUG($db, "Check office network for ip: $ip");
    $subnets = get_records_sql($db, 'SELECT * FROM subnets WHERE office = 1');
    
    foreach ($subnets as $row) {
        if ($ip_aton >= (int)$row['ip_int_start'] && $ip_aton <= (int)$row['ip_int_stop']) {
            LOG_DEBUG($db, "ip: $ip [$ip_aton] found in office {$row['subnet']}: [" . $row['ip_int_start'] . ".." . $row['ip_int_stop'] . "]");
            return $row;
        }
    }
    
    LOG_DEBUG($db, "ip $ip not found in office network!");
    return null;
}

function get_notify_subnet($db, $ip)
{   
    if (empty($ip)) {
        return 0;
    }
    
    $office_subnet = get_office_subnet($db, $ip);
    if ($office_subnet && isset($office_subnet['notify'])) {
        return (int)$office_subnet['notify'];
    }
    return 0;
}

function is_our_network($db, $ip)
{
    if (!isset($ip)) {
        return 0;
    }
    if (is_hotspot($db, $ip)) {
        return 1;
    }
    if (is_office($db, $ip)) {
        return 1;
    }
    return 0;
}

function get_const($const_name)
{
    global $config;
    if (isset($config[$const_name])) {
        return $config[$const_name];
    }
    return NULL;
}

function get_eye_version($db)
{
    $v_table = get_record_sql($db, "SELECT version FROM version");
    if (!empty($v_table)) {
        return $v_table['version'];
    }
    return NULL;
}


function getNotifyFlags(): array {
    return [
        WEB_NOTIFY_NONE   => NOTIFY_NONE,
        WEB_NOTIFY_CREATE => NOTIFY_CREATE,
        WEB_NOTIFY_UPDATE => NOTIFY_UPDATE,
        WEB_NOTIFY_DELETE => NOTIFY_DELETE,
    ];
}

function getNotifyLabels(): array {
    return [
        NOTIFY_NONE   => WEB_NOTIFY_NONE,
        NOTIFY_CREATE => WEB_NOTIFY_CREATE,
        NOTIFY_UPDATE => WEB_NOTIFY_UPDATE,
        NOTIFY_DELETE => WEB_NOTIFY_DELETE,
    ];
}


function printFlagsByFirstLetter(int $flags): string {
    if ($flags === 0) {
        return 'x';
    }

    $flagLabels = getNotifyLabels();
    
    $activeLetters = [];
    $fullLabels = [];
    
    foreach ($flagLabels as $flagValue => $label) {
        if ($flagValue === 0) continue;
        
        if (($flags & $flagValue) === $flagValue) {
            $firstLetter = mb_substr($label, 0, 1, 'UTF-8');
            $activeLetters[] = $firstLetter;
            $fullLabels[] = $label;
        }
    }
    
    sort($activeLetters);
    $letters = implode('', $activeLetters);
    $tooltipText = implode(', ', $fullLabels);
    
    return '<span title="' . htmlspecialchars($tooltipText) . '">' . htmlspecialchars($letters) . '</span>';
}


function renderNotifyCombobox(string $name, int $selectedFlags = 0, array $attributes = []): string {
    $labels = getNotifyLabels();
    $flags = getNotifyFlags();
    
    // Собираем атрибуты
    $attrString = '';
    foreach ($attributes as $key => $value) {
        $attrString .= ' ' . htmlspecialchars($key) . '="' . htmlspecialchars($value) . '"';
    }
    
    // Предопределенные комбинации с читаемыми названиями
    $combinations = [
        NOTIFY_NONE => $labels[NOTIFY_NONE],
        NOTIFY_CREATE => $labels[NOTIFY_CREATE],
        NOTIFY_UPDATE => $labels[NOTIFY_UPDATE],
        NOTIFY_DELETE => $labels[NOTIFY_DELETE],
        NOTIFY_CREATE | NOTIFY_UPDATE => $labels[NOTIFY_CREATE] . ' + ' . $labels[NOTIFY_UPDATE],
        NOTIFY_CREATE | NOTIFY_DELETE => $labels[NOTIFY_CREATE] . ' + ' . $labels[NOTIFY_DELETE],
        NOTIFY_UPDATE | NOTIFY_DELETE => $labels[NOTIFY_UPDATE] . ' + ' . $labels[NOTIFY_DELETE],
        NOTIFY_CREATE | NOTIFY_UPDATE | NOTIFY_DELETE => $labels[NOTIFY_CREATE] . ' + ' . $labels[NOTIFY_UPDATE] . ' + ' . $labels[NOTIFY_DELETE],
    ];
    
    $html = '<select name="' . htmlspecialchars($name) . '"' . $attrString . '>';
    
    foreach ($combinations as $value => $label) {
        $isSelected = ($selectedFlags === $value);
        $selected = $isSelected ? ' selected' : '';
        
        $html .= '<option value="' . $value . '"' . $selected . '>'
               . htmlspecialchars($label)
               . '</option>';
    }
    
    $html .= '</select>';
    return $html;
}

/**
 * Проверяет, установлен ли флаг создания
 */
function isNotifyCreate(int $flags): bool {
    return ($flags & NOTIFY_CREATE) === NOTIFY_CREATE;
}

/**
 * Проверяет, установлен ли флаг изменения
 */
function isNotifyUpdate(int $flags): bool {
    return ($flags & NOTIFY_UPDATE) === NOTIFY_UPDATE;
}

/**
 * Проверяет, установлен ли флаг удаления
 */
function isNotifyDelete(int $flags): bool {
    return ($flags & NOTIFY_DELETE) === NOTIFY_DELETE;
}

/**
 * Проверяет, отключены ли все уведомления
 */
function isNotifyNone(int $flags): bool {
    return $flags === NOTIFY_NONE;
}

/**
 * Проверяет, установлен ли конкретный флаг
 */
function hasNotifyFlag(int $flags, int $flagToCheck): bool {
    return ($flags & $flagToCheck) === $flagToCheck;
}

/**
 * Устанавливает флаг(и)
 */
function setNotifyFlag(int &$flags, int $flagToSet): void {
    $flags |= $flagToSet;
}

/**
 * Снимает флаг(и)
 */
function unsetNotifyFlag(int &$flags, int $flagToUnset): void {
    $flags &= ~$flagToUnset;
}

/**
 * Преобразует массив выбранных значений в битовую маску
 */
function arrayToNotifyFlags(array $selectedValues): int {
    $flags = NOTIFY_NONE;
    foreach ($selectedValues as $value) {
        $flags |= (int)$value;
    }
    return $flags;
}

/**
 * Проверяет, является ли OU системным (используется по умолчанию для пользователей или хотспотов)
 *
 * @param PDO $db
 * @param int $ou_id
 * @return bool
 */
function is_system_ou($db, $ou_id = null) {
    if (empty($ou_id) || !is_numeric($ou_id) || $ou_id <= 0) {
        return false;
    }
    $sql = "SELECT 1 FROM ou WHERE id = ? AND (default_users = 1 OR default_hotspot = 1)";
    return !empty(get_record_sql($db, $sql, [$ou_id]));
}

// === The batch maps of the list pages ===

// The list pages of eye show up to 500 rows at once, and the single-record helpers above
// make a query of the reference table for every row of the page: up to a few thousands of
// queries per page view. The helpers of the block fetch the reference data of the whole
// page with one query per table and return the maps by the key of the row, so the loop of
// the page makes no queries at all.

// The values are bound into the {IN} mark of the query in chunks of 500, the callback of
// every chunk fills the map: the internal tool of the block, the query of the caller must
// carry the {IN} mark
function batch_by_values($db, $values, $sql, $callback)
{
    $map = [];
    $values = array_values(array_unique((array)$values));
    $values = array_filter($values, function ($value) { return $value !== null && (string)$value !== ''; });
    if (empty($values)) {
        return $map;
    }

    foreach (array_chunk($values, 500) as $chunk) {
        $marks = implode(',', array_fill(0, count($chunk), '?'));
        $rows = get_records_sql($db, str_replace('{IN}', $marks, $sql), array_values($chunk));
        if (!empty($rows)) {
            $callback($rows, $map);
        }
    }
    return $map;
}

// The name of the record of a reference table by the list of the ids: the query of the
// caller must select the id as the first column and the name as the second one
function get_id_name_map($db, $sql, $ids)
{
    return batch_by_values($db, $ids, $sql, function ($rows, &$map) {
        foreach ($rows as $row) {
            $values = array_values($row);
            $map[(int)$values[0]] = (string)$values[1];
        }
    });
}

function get_group_names_map($db, $group_ids)
{
    return get_id_name_map($db, "SELECT id, group_name FROM group_list WHERE id IN ({IN})", $group_ids);
}

function get_queue_names_map($db, $queue_ids)
{
    return get_id_name_map($db, "SELECT id, queue_name FROM queue_list WHERE id IN ({IN})", $queue_ids);
}

// The aliases of the auth records of the page: the rows of the map keep the alias as the
// single-record helpers do, the page escapes the alias itself
function get_auth_aliases_map($db, $auth_ids)
{
    return batch_by_values($db, $auth_ids,
        "SELECT auth_id, alias FROM user_auth_alias WHERE auth_id IN ({IN})",
        function ($rows, &$map) {
            foreach ($rows as $row) {
                $map[(int)$row['auth_id']][] = ['alias' => $row['alias']];
            }
        });
}

// The counts of the address records of the users of the page, the same rule as in
// get_auth_count(): the removed records are not counted
function get_auth_counts_map($db, $user_ids)
{
    return batch_by_values($db, $user_ids,
        "SELECT user_id, COUNT(id) AS cnt FROM user_auth WHERE deleted = 0 AND user_id IN ({IN}) GROUP BY user_id",
        function ($rows, &$map) {
            foreach ($rows as $row) {
                $map[(int)$row['user_id']] = (int)$row['cnt'];
            }
        });
}

// The address records whose state does not follow the state of their user: the cell of
// the list is painted by this sign, and a record per user is asked by a single query
// which compares both tables at once
function get_auth_mismatch_map($db, $user_ids)
{
    return batch_by_values($db, $user_ids,
        "SELECT UA.user_id, COUNT(UA.id) AS cnt FROM user_auth UA
         JOIN user_list U ON U.id = UA.user_id
         WHERE UA.deleted = 0 AND UA.enabled <> U.enabled AND UA.user_id IN ({IN})
         GROUP BY UA.user_id",
        function ($rows, &$map) {
            foreach ($rows as $row) {
                $map[(int)$row['user_id']] = (int)$row['cnt'];
            }
        });
}

// The counts of the rules of the users of the page, the same rule as in the counters of
// the single record
function get_rules_counts_map($db, $user_ids)
{
    return batch_by_values($db, $user_ids,
        "SELECT user_id, COUNT(id) AS cnt FROM auth_rules WHERE user_id IN ({IN}) GROUP BY user_id",
        function ($rows, &$map) {
            foreach ($rows as $row) {
                $map[(int)$row['user_id']] = (int)$row['cnt'];
            }
        });
}

// The names of the organizational units of the page, the same rule as in get_ou(): an
// unknown identifier gives nothing
function get_ou_names_map($db, $ou_ids)
{
    return get_id_name_map($db, "SELECT id, ou_name FROM ou WHERE id IN ({IN})", $ou_ids);
}

// The vendors of the macs of the page: a mac gives up to four prefixes of the oui and the
// query takes all of them at once, the display string is built by the same rule as in
// get_mac_vendor(): the address when it is set, the name otherwise
function get_mac_vendor_names_map($db, $macs)
{
    $prefixes = [];
    foreach ((array)$macs as $mac) {
        $dotted = mac_dotted($mac);
        if (empty($dotted)) { continue; }
        foreach ([$dotted, substr($dotted, 0, 14), substr($dotted, 0, 11), substr($dotted, 0, 8)] as $prefix) {
            if (!empty($prefix)) { $prefixes[] = $prefix; }
        }
    }

    return batch_by_values($db, $prefixes,
        "SELECT oui, companyname, companyaddress FROM mac_vendors WHERE oui IN ({IN})",
        function ($rows, &$map) {
            foreach ($rows as $row) {
                $address = $row['companyaddress'] ?? null;
                $name = $row['companyname'] ?? null;
                $map[$row['oui']] = !empty($address) ? $address : ($name ?? '');
            }
        });
}

// The vendor of one mac from the map of get_mac_vendor_names_map(): the same priority of
// the prefixes as in get_mac_vendor(), the empty string when the map has no vendor
function mac_vendor_from_map($vendor_names_map, $mac)
{
    $dotted = mac_dotted($mac);
    if (empty($dotted)) {
        return '';
    }

    $prefixes = [$dotted, substr($dotted, 0, 14), substr($dotted, 0, 11), substr($dotted, 0, 8)];
    foreach ($prefixes as $prefix) {
        if (!empty($prefix) && isset($vendor_names_map[$prefix])) {
            return $vendor_names_map[$prefix];
        }
    }
    return '';
}

// The connection of every auth of the page: the first connection wins as in
// get_connection(), the order of the print fixes the choice which was random there
function get_connections_map($db, $auth_ids)
{
    return batch_by_values($db, $auth_ids,
        "SELECT C.auth_id, D.id AS device_id, D.device_name, DP.port " .
        "FROM connections AS C, device_ports AS DP, devices AS D " .
        "WHERE D.deleted = 0 AND D.id = DP.device_id AND DP.id = C.port_id AND C.auth_id IN ({IN}) " .
        "ORDER BY C.auth_id, D.id, DP.port",
        function ($rows, &$map) {
            foreach ($rows as $row) {
                $auth_id = (int)$row['auth_id'];
                if (isset($map[$auth_id])) { continue; }
                $map[$auth_id] = ['id' => (int)$row['device_id'], 'device_name' => $row['device_name'], 'port' => $row['port']];
            }
        });
}

$config["org_name"] = get_option($db_link, 32);

$config["version"] = get_eye_version($db_link);

$config["KB"] = get_option($db_link, 1);
if ($config["KB"] == 0) {
    $config["KB"] = 1000;
}
if ($config["KB"] == 1) {
    $config["KB"] = 1024;
}

$config["debug"] = get_option($db_link, 34);
$config["log_level"] = get_option($db_link, 53);
if ($config["debug"]) {
    $config["log_level"] = 255;
}
$config["send_email"] = get_option($db_link, 51);
$config["admin_email"] = get_option($db_link, 21);
$config["sender_email"] = get_option($db_link, 52);
$config["snmp_default_version"] = get_option($db_link, 9);
$config["snmp_default_community"] = get_option($db_link, 11);
$config["auto_mac_rule"] = get_option($db_link, 64);

$config["traffic_ipstat_history"] = get_option($db_link, 56);

$config["cacti_url"] = rtrim(get_option($db_link, 58), '/');
if (preg_match('/127.0.0.1/', $config["cacti_url"])) {
    $config["cacti_url"] = NULL;
}

$config["nagios_url"] = rtrim(get_option($db_link, 57), '/') . '/cgi-bin/';
if (preg_match('/127.0.0.1/', $config["nagios_url"])) {
    $config["nagios_url"] = NULL;
}

$config["monitoring_system"] = get_option($db_link, 74);
$config["zabbix_api_url"] = get_option($db_link, 75);
$config["zabbix_api_key"] = get_option($db_link, 76);
$config["zabbix_url"] = zabbix_site_url($config["zabbix_api_url"]);

$config["torrus_url"] = rtrim(get_option($db_link, 59), '/') . '?nodeid=if//HOST_IP//IF_NAME////inoutbps';
if (preg_match('/127.0.0.1/', $config["torrus_url"])) {
    $config["torrus_url"] = NULL;
}

$config["dns_server"] = get_option($db_link, 3);
$config["dns_server_type"] = get_option($db_link, 70);

$ou = get_record_sql($db_link, "SELECT id FROM ou WHERE default_users = 1");
if (empty($ou)) {
    $config["default_user_ou_id"] = 0;
} else {
    $config["default_user_ou_id"] = $ou['id'];
}

$ou = get_record_sql($db_link, "SELECT id FROM ou WHERE default_hotspot=1");
if (empty($ou)) {
    $config["default_hotspot_ou_id"] = $config["default_user_ou_id"];
} else {
    $config["default_hotspot_ou_id"] = $ou['id'];
}

$config["init"] = 1;

require_once($_SERVER['DOCUMENT_ROOT'] . "/inc/zabbix.php");
require_once($_SERVER['DOCUMENT_ROOT'] . "/inc/zabbix_host.php");
require_once($_SERVER['DOCUMENT_ROOT'] . "/inc/zabbix_device.php");

clean_dns_cache($db_link);
//clean_unreferensed_rules($db_link);
