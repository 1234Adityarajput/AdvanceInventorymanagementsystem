<?php
/**
 * Lightweight PDO-compatible adapter for Cloudflare D1 over HTTP REST API.
 */
class D1PDOStatement {
	/** @var D1PDO */
	private $pdo;
	/** @var string */
	private $sql;
	/** @var array */
	private $rows = [];
	/** @var int */
	private $cursor = 0;
	/** @var int */
	private $changes = 0;
	/** @var bool */
	private $isSelect = false;

	public function __construct(D1PDO $pdo, string $sql) {
		$this->pdo = $pdo;
		$this->sql = $sql;
		$trimmed = ltrim($sql);
		$this->isSelect = (bool) preg_match('/^(SELECT|PRAGMA|WITH)\b/i', $trimmed);
	}

	public function execute(?array $params = null): bool {
		$params = $params ?? [];
		[$compiledSql, $orderedParams] = $this->compileNamedParameters($this->sql, $params);
		$result = $this->pdo->executeD1($compiledSql, $orderedParams);

		$this->rows = $result['results'] ?? [];
		$this->cursor = 0;
		$this->changes = isset($result['meta']['changes']) ? (int) $result['meta']['changes'] : 0;
		return true;
	}

	public function fetch(int $mode = PDO::FETCH_ASSOC) {
		if ($this->cursor >= count($this->rows)) {
			return false;
		}
		$row = $this->rows[$this->cursor++];
		return $this->formatRow($row, $mode);
	}

	public function fetchAll(int $mode = PDO::FETCH_ASSOC): array {
		$out = [];
		while ($this->cursor < count($this->rows)) {
			$out[] = $this->formatRow($this->rows[$this->cursor++], $mode);
		}
		return $out;
	}

	public function fetchColumn(int $column = 0) {
		$row = $this->fetch(PDO::FETCH_NUM);
		if ($row === false) {
			return false;
		}
		return $row[$column] ?? false;
	}

	public function rowCount(): int {
		if ($this->isSelect) {
			return count($this->rows);
		}
		return $this->changes;
	}

	public function closeCursor(): bool {
		$this->rows = [];
		$this->cursor = 0;
		return true;
	}

	private function formatRow(array $row, int $mode) {
		if ($mode === PDO::FETCH_NUM) {
			return array_values($row);
		}
		if ($mode === PDO::FETCH_BOTH) {
			return array_merge($row, array_values($row));
		}
		return $row;
	}

	/**
	 * Convert :named parameters to positional ? placeholders while ignoring quoted literals.
	 */
	private function compileNamedParameters(string $sql, array $params): array {
		if (empty($params)) {
			return [$sql, []];
		}

		// Positional parameters passed as a 0-indexed list
		if (array_keys($params) === range(0, count($params) - 1)) {
			return [$sql, $params];
		}

		// Normalize keys so both 'name' and ':name' work
		$normalized = [];
		foreach ($params as $key => $value) {
			$cleanKey = ltrim((string) $key, ':');
			$normalized[$cleanKey] = $value;
		}

		$orderedParams = [];
		$len = strlen($sql);
		$out = '';
		$inSingleQuote = false;
		$inDoubleQuote = false;
		$inBacktick = false;

		for ($i = 0; $i < $len; $i++) {
			$ch = $sql[$i];

			if ($ch === "'" && !$inDoubleQuote && !$inBacktick) {
				if ($inSingleQuote && $i + 1 < $len && $sql[$i + 1] === "'") {
					$out .= "''";
					$i++;
					continue;
				}
				$inSingleQuote = !$inSingleQuote;
				$out .= $ch;
				continue;
			}
			if ($ch === '"' && !$inSingleQuote && !$inBacktick) {
				$inDoubleQuote = !$inDoubleQuote;
				$out .= $ch;
				continue;
			}
			if ($ch === '`' && !$inSingleQuote && !$inDoubleQuote) {
				$inBacktick = !$inBacktick;
				$out .= $ch;
				continue;
			}

			if (!$inSingleQuote && !$inDoubleQuote && !$inBacktick && $ch === ':') {
				if (preg_match('/\G:([a-zA-Z_][a-zA-Z0-9_]*)/', $sql, $matches, 0, $i)) {
					$paramName = $matches[1];
					if (!array_key_exists($paramName, $normalized)) {
						throw new PDOException("Missing bound parameter: :$paramName");
					}
					$orderedParams[] = $normalized[$paramName];
					$out .= '?';
					$i += strlen($matches[0]) - 1;
					continue;
				}
			}

			$out .= $ch;
		}

		return [$out, $orderedParams];
	}
}

class D1PDO {
	/** @var string */
	private $accountId;
	/** @var string */
	private $databaseId;
	/** @var string */
	private $apiToken;
	/** @var int */
	private $lastInsertId = 0;

	public function __construct(string $accountId, string $databaseId, string $apiToken) {
		if ($accountId === '' || $databaseId === '' || $apiToken === '') {
			throw new PDOException('Cloudflare D1 credentials are missing. Set CF_ACCOUNT_ID, CF_D1_DATABASE_ID, and CF_API_TOKEN.');
		}
		if (!function_exists('curl_init')) {
			throw new PDOException('PHP cURL extension is required for Cloudflare D1.');
		}
		$this->accountId = $accountId;
		$this->databaseId = $databaseId;
		$this->apiToken = $apiToken;
	}

	public function setAttribute(int $attribute, $value): bool {
		return true;
	}

	public function prepare(string $sql): D1PDOStatement {
		return new D1PDOStatement($this, $sql);
	}

	public function query(string $sql): D1PDOStatement {
		$stmt = $this->prepare($sql);
		$stmt->execute();
		return $stmt;
	}

	public function exec(string $sql): int {
		$stmt = $this->prepare($sql);
		$stmt->execute();
		return $stmt->rowCount();
	}

	public function lastInsertId(?string $name = null): string {
		return (string) $this->lastInsertId;
	}

	public function executeD1(string $sql, array $params = []): array {
		$url = sprintf(
			'https://api.cloudflare.com/client/v4/accounts/%s/d1/database/%s/query',
			rawurlencode($this->accountId),
			rawurlencode($this->databaseId)
		);

		$payload = [
			'sql' => $sql,
			'params' => array_values($params),
		];

		$ch = curl_init($url);
		curl_setopt_array($ch, [
			CURLOPT_POST => true,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 15,
			CURLOPT_HTTPHEADER => [
				'Authorization: Bearer ' . $this->apiToken,
				'Content-Type: application/json',
			],
			CURLOPT_POSTFIELDS => json_encode($payload),
		]);

		$raw = curl_exec($ch);
		$curlErr = curl_error($ch);
		$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if ($raw === false) {
			throw new PDOException('Cloudflare D1 request failed: ' . $curlErr);
		}

		$decoded = json_decode($raw, true);
		if (!is_array($decoded) || empty($decoded['success'])) {
			$errMsg = 'Cloudflare D1 query error (HTTP ' . $httpCode . ')';
			if (!empty($decoded['errors'][0]['message'])) {
				$errMsg .= ': ' . $decoded['errors'][0]['message'];
			}
			throw new PDOException($errMsg);
		}

		$firstResult = $decoded['result'][0] ?? [];
		if (isset($firstResult['meta']['last_row_id'])) {
			$this->lastInsertId = (int) $firstResult['meta']['last_row_id'];
		}

		return $firstResult;
	}
}
?>
