<?php

declare(strict_types=1);

// Dedicated empty, network-disabled MySQL instance. There is no PrestaShop bootstrap.
if (PHP_SAPI !== 'cli' || !isset($argv[1]) || !str_starts_with($argv[1], '/tmp/jet06c-sql.') || !str_ends_with($argv[1], '/mysql.sock')) exit(2);

define('_DB_NAME_', 'jet06c_regression');
define('_DB_PREFIX_', 'fixture_');

function connection(): PDO
{
    return new PDO('mysql:unix_socket=' . $GLOBALS['argv'][1] . ';charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

function pSQL(string $value, bool $html = false): string { return substr(Db::getInstance()->pdo->quote($value), 1, -1); }

class Configuration
{
    // Every worker starts with the same stale configuration snapshot.
    public static function get(string $key): int { return 1; }
    public static function updateValue(string $key, int $number): bool { return true; }
}

class Db
{
    public const INSERT_IGNORE = 2;
    private static ?self $instance = null;
    private int $affected = 0;

    public static function getInstance(): self
    {
        $pdo = self::$instance?->pdo ?? connection();
        $pdo->exec('USE `' . _DB_NAME_ . '`');
        return self::$instance ??= new self($pdo);
    }

    public function __construct(public PDO $pdo) {}
    public function execute(string $sql, bool $cache = true): bool { return $this->pdo->exec($sql) !== false; }
    public function executeS(string $sql, bool $array = true, bool $cache = true): array { return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
    public function getValue(string $sql, bool $cache = true): mixed { return $this->pdo->query($sql . ' LIMIT 1')->fetchColumn(); }
    public function getRow(string $sql, bool $cache = true): array|false { return $this->pdo->query($sql . ' LIMIT 1')->fetch(PDO::FETCH_ASSOC); }
    public function Affected_Rows(): int { return $this->affected; }

    public function insert(string $table, array $data, bool $nulls, bool $cache, int $type): bool
    {
        $keys = implode('`, `', array_keys($data));
        $values = implode(', ', array_fill(0, count($data), '?'));
        $statement = $this->pdo->prepare('INSERT IGNORE INTO `' . _DB_PREFIX_ . $table . '` (`' . $keys . '`) VALUES (' . $values . ')');
        $data = array_map(static fn ($value) => is_string($value) ? stripslashes($value) : $value, $data);
        return $statement->execute(array_values($data));
    }

    public function update(string $table, array $data, string $where, int $limit, bool $nulls, bool $cache): bool
    {
        $columns = implode(', ', array_map(static fn (string $key): string => '`' . $key . '` = ?', array_keys($data)));
        $statement = $this->pdo->prepare('UPDATE `' . _DB_PREFIX_ . $table . '` SET ' . $columns . ' WHERE ' . $where . ' LIMIT ' . $limit);
        $data = array_map(static fn ($value) => is_string($value) ? stripslashes($value) : $value, $data);
        $result = $statement->execute(array_values($data));
        $this->affected = $statement->rowCount();
        return $result;
    }
}

require dirname(__DIR__) . '/src/Model/JetSubmissionStore.php';
use PrestaShop\Module\CreditJet\Model\JetSubmissionStore;

if (isset($argv[2], $argv[3])) {
    fgets(STDIN);
    $store = new JetSubmissionStore();
    $key = hash('sha256', $argv[2]);
    $cart = (int) $argv[3] ?: null;
    $result = $store->exclusive($key, static function () use ($store, $key, $cart): array {
        $claim = $store->claim($key, ['cart_scope' => $cart, 'shop_id' => 1, 'flow' => $cart ? 'cart' : 'product',
            'card' => 0, 'cart_id' => $cart ?? 0, 'source' => str_repeat('a', 64), 'body_proof' => str_repeat('b', 64),
            'delivery_plan' => str_repeat('c', 64)]);
        if ($claim === null || $claim['state'] !== 'claimed') return [];
        return $store->reserve($store->transition($claim, 'reconciled'), 'merchant-fixture');
    });
    echo (int) ($result['bank_number'] ?? 0), "\n";
    exit;
}

$pdo = connection();
$pdo->exec('CREATE DATABASE `' . _DB_NAME_ . '`');
$pdo->exec('USE `' . _DB_NAME_ . '`');
$schema = str_replace('ps_', _DB_PREFIX_, file_get_contents(dirname(__DIR__) . '/sql/install.sql'));
foreach (array_filter(array_map('trim', explode(';', $schema))) as $statement) $pdo->exec($statement);
$workers = [];
foreach ([['a', 0], ['b', 0], ['c', 0], ['d', 0], ['same', 0], ['same', 0], ['cart-a', 81], ['cart-b', 81]] as [$key, $cart]) {
    $process = proc_open([PHP_BINARY, __FILE__, $argv[1], $key, (string) $cart], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!$process) throw new RuntimeException('Unable to start isolated SQL worker.');
    $workers[] = [$process, $pipes];
}
foreach ($workers as [, $pipes]) { fwrite($pipes[0], "start\n"); fclose($pipes[0]); }
$numbers = [];
foreach ($workers as [$process, $pipes]) {
    $numbers[] = (int) stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0 || $errors !== '') throw new RuntimeException($errors);
}
sort($numbers);
if ($numbers !== [0, 0, 1, 2, 3, 4, 5, 6]) throw new RuntimeException('SQL claims or atomic bank allocation violated uniqueness.');
echo "PASS eight concurrent workers against isolated MySQL. Six unique reservations and two duplicate attempts rejected.\n";
