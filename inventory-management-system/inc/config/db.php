<?php
	require_once(__DIR__ . '/d1.php');

	// Connect to Cloudflare D1 database
	try {
		$conn = new D1PDO(CF_ACCOUNT_ID, CF_D1_DATABASE_ID, CF_API_TOKEN);
		$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	} catch (PDOException $e) {
		$errorMessage = $e->getMessage();
		echo $errorMessage;
		exit();
	}
?>
