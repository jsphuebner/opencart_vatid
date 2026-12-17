<?php
// Run with php -n so the VIES HTTP calls can be simulated without network access.
if (extension_loaded('curl')) {
	exit("Run this test with php -n tests/vat_id_test.php\n");
}
foreach (array('CURLOPT_RETURNTRANSFER', 'CURLOPT_CONNECTTIMEOUT', 'CURLOPT_TIMEOUT', 'CURLOPT_FOLLOWLOCATION', 'CURLOPT_SSL_VERIFYPEER', 'CURLOPT_SSL_VERIFYHOST', 'CURLINFO_HTTP_CODE') as $index => $constant) {
	define($constant, $index + 1);
}
if (!function_exists('curl_init')) {
	function curl_init($url) { $GLOBALS['requested_url'] = $url; return true; }
	function curl_setopt_array($curl, $options) { return true; }
	function curl_exec($curl) { return $GLOBALS['response']; }
	function curl_getinfo($curl, $option) { return $GLOBALS['status']; }
	function curl_close($curl) {}
}

define('DIR_SYSTEM', dirname(__DIR__) . '/upload/system/');
require DIR_SYSTEM . 'library/vat_id.php';

class TestRegistry {
	public $values;
	public function get($key) { return isset($this->values[$key]) ? $this->values[$key] : null; }
}
class TestConfig {
	public function get($key) { return 1; }
}
class TestCart {
	public $shipping = true;
	public function hasShipping() { return $this->shipping; }
}
function check($condition, $message) {
	if (!$condition) {
		throw new Exception($message);
	}
}

$registry = new TestRegistry();
$registry->values = array('session' => (object)array('data' => array()), 'config' => new TestConfig(), 'cart' => new TestCart());
$vat = new VatId($registry);
$settings = new ReflectionProperty('VatId', 'settings');
$settings->setAccessible(true);
$settings->setValue($vat, array('field_id' => 1, 'tax_rate_ids' => array(3)));
$address = array('country_id' => 2, 'custom_field' => array(1 => 'de 123456789'));
$registry->values['session']->data['payment_address'] = $address;
$registry->values['session']->data['shipping_address'] = array('country_id' => 2);
$GLOBALS['status'] = 200;
$GLOBALS['response'] = '{"isValid":true,"userError":"VALID"}';
check($vat->validate($address, 'DE') === '', 'valid number rejected');
check($GLOBALS['requested_url'] === 'https://ec.europa.eu/taxation_customs/vies/rest-api/ms/DE/vat/123456789', 'incorrect VIES URL');
check($vat->verified($address), 'valid result not bound to address');
check($vat->exemptRate(3), 'configured VAT rate not exempted');
check(!$vat->exemptRate(4), 'unconfigured tax rate exempted');
$registry->values['session']->data['payment_address']['country_id'] = 1;
$registry->values['session']->data['vat_id_verified']['country_id'] = 1;
check(!$vat->exemptRate(3), 'domestic address exempted');
$registry->values['session']->data['payment_address'] = $address;
$registry->values['session']->data['vat_id_verified']['country_id'] = 2;
$registry->values['session']->data['shipping_address']['country_id'] = 1;
check(!$vat->exemptRate(3), 'different shipping country exempted');
$registry->values['cart']->shipping = false;
check($vat->exemptRate(3), 'non-shipping order not exempted');
$changed = $address;
$changed['custom_field'][1] = 'DE987654321';
check(!$vat->verified($changed), 'changed VAT ID reused verification');
$changed = $address;
$changed['country_id'] = 1;
check(!$vat->verified($changed), 'changed country reused verification');
$registry->values['session']->data['vat_id_verified']['time'] = time() - 86401;
check(!$vat->verified($address), 'expired verification accepted');

$GLOBALS['response'] = '{"isValid":false,"userError":"INVALID"}';
check($vat->validate($address, 'DE') === 'error_vat_id_invalid', 'invalid number accepted');
check(!$vat->verified($address), 'invalid result retained verification');
$GLOBALS['response'] = '{"isValid":true,"userError":"SERVICE_UNAVAILABLE"}';
check($vat->validate($address, 'DE') === 'error_vat_id_unavailable', 'service error accepted');
$GLOBALS['response'] = '{"isValid":true,"userError":[]}';
check($vat->validate($address, 'DE') === 'error_vat_id_unavailable', 'malformed response accepted');
$GLOBALS['response'] = '{"isValid":true,"userError":null}';
check($vat->validate($address, 'DE') === 'error_vat_id_unavailable', 'null error code accepted');
$GLOBALS['status'] = 503;
check($vat->validate($address, 'DE') === 'error_vat_id_unavailable', 'HTTP error accepted');
check($vat->validate($address, 'FR') === 'error_vat_id_invalid', 'mismatched billing country accepted');
check($vat->validate(array('custom_field' => array()), 'DE') === '', 'empty optional field rejected');

class TestDb {
	public $queries = 0;
	public function query($sql) { $this->queries++; return (object)array('num_rows' => 1, 'row' => array('iso_code_2' => 'DE')); }
}
define('DB_PREFIX', 'oc_');
$registry->values['db'] = new TestDb();
$registry->values['cart']->shipping = true;
$registry->values['session']->data = array('payment_address' => $address, 'shipping_address' => array('country_id' => 2));
$GLOBALS['response'] = '{"isValid":true,"userError":"VALID"}';
$GLOBALS['status'] = 200;
check($vat->exemptRate(3), 'lazy verification did not exempt VAT');
$registry->values['session']->data = array('payment_address' => $address, 'shipping_address' => array('country_id' => 2));
$GLOBALS['response'] = '{"isValid":false,"userError":"INVALID"}';
check(!$vat->exemptRate(3), 'invalid number exempted by lazy verification');
$GLOBALS['response'] = '{"isValid":true,"userError":"VALID"}';
check(!$vat->exemptRate(3), 'failed verification retried immediately');
echo "VAT ID tests passed\n";
