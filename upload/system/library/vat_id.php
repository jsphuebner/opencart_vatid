<?php
class VatId {
	private $registry;
	private $settings;

	public function __construct($registry) {
		$this->registry = $registry;
		$this->settings = require DIR_SYSTEM . 'config/vat_id.php';
	}

	public function fieldId() {
		if ((int)$this->settings['field_id']) {
			return (int)$this->settings['field_id'];
		}

		static $detected = null;
		if ($detected === null) {
			$detected = 0;
			$db = $this->registry->get('db');
			$config = $this->registry->get('config');
			if ($db && $config) {
				$query = $db->query("SELECT cf.custom_field_id FROM `" . DB_PREFIX . "custom_field` cf LEFT JOIN `" . DB_PREFIX . "custom_field_description` cfd ON (cf.custom_field_id = cfd.custom_field_id) WHERE cf.location = 'address' AND cf.type = 'text' AND cf.status = '1' AND cfd.language_id = '" . (int)$config->get('config_language_id') . "' AND (cfd.name LIKE '%VAT%' OR cfd.name LIKE '%USt%' OR cfd.name LIKE '%Umsatzsteuer%') ORDER BY cf.sort_order ASC, cf.custom_field_id ASC LIMIT 1");
				if ($query->num_rows) {
					$detected = (int)$query->row['custom_field_id'];
				}
			}
		}
		return $detected;
	}

	public function number($address) {
		$id = $this->fieldId();
		$value = isset($address['custom_field'][$id]) ? $address['custom_field'][$id] : '';
		return is_string($value) ? strtoupper(preg_replace('/\s+/', '', $value)) : '!';
	}

	public function verified($address) {
		$session = $this->registry->get('session');
		$number = $this->number($address);
		return $number !== '' && isset($address['country_id'], $session->data['vat_id_verified']) &&
			$session->data['vat_id_verified']['number'] === $number &&
			$session->data['vat_id_verified']['country_id'] == $address['country_id'] &&
			$session->data['vat_id_verified']['time'] >= time() - 86400;
	}

	public function validate($address, $country_code) {
		$session = $this->registry->get('session');
		unset($session->data['vat_id_verified']);
		$number = $this->number($address);
		if ($number === '') {
			return '';
		}
		$error = $this->check($address, $country_code, $number);
		if ($error) {
			$session->data['vat_id_failed'] = array('number' => $number, 'country_id' => isset($address['country_id']) ? $address['country_id'] : 0, 'time' => time());
			if ($error === 'error_vat_id_unavailable' && $this->registry->get('log')) {
				$this->registry->get('log')->write('VAT ID verification unavailable for ' . $number);
			}
		} else {
			unset($session->data['vat_id_failed']);
		}
		return $error;
	}

	private function check($address, $country_code, $number) {
		$session = $this->registry->get('session');

		$prefix = substr($number, 0, 2);
		$countries = array('AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DE', 'DK', 'EE', 'EL', 'ES', 'FI', 'FR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK', 'XI');
		$country_code = strtoupper($country_code);
		if ($country_code === 'GR') {
			$country_code = 'EL';
		}
		if (!preg_match('/^[A-Z]{2}[A-Z0-9]{2,12}$/D', $number) || !in_array($prefix, $countries, true) ||
			($prefix !== $country_code && !($prefix === 'XI' && $country_code === 'GB'))) {
			return 'error_vat_id_invalid';
		}

		if (!function_exists('curl_init')) {
			return 'error_vat_id_unavailable';
		}
		$url = 'https://ec.europa.eu/taxation_customs/vies/rest-api/ms/' . $prefix . '/vat/' . substr($number, 2);
		$curl = curl_init($url);
		curl_setopt_array($curl, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 5,
			CURLOPT_TIMEOUT => 15,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2
		));
		$body = curl_exec($curl);
		$status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
		curl_close($curl);
		$result = is_string($body) ? json_decode($body, true) : null;
		if ($status !== 200 || !is_array($result) || !isset($result['isValid']) || !is_bool($result['isValid'])) {
			return 'error_vat_id_unavailable';
		}
		if (array_key_exists('userError', $result) && !is_string($result['userError'])) {
			return 'error_vat_id_unavailable';
		}
		$error = isset($result['userError']) && is_string($result['userError']) ? $result['userError'] : '';
		if (!$result['isValid'] && $error === 'INVALID') {
			return 'error_vat_id_invalid';
		}
		if (!$result['isValid'] || ($error !== '' && $error !== 'VALID')) {
			return 'error_vat_id_unavailable';
		}
		$session->data['vat_id_verified'] = array('number' => $number, 'country_id' => $address['country_id'], 'time' => time());
		return '';
	}

	private function ensureVerified($address) {
		if ($this->verified($address)) {
			return true;
		}

		$number = $this->number($address);
		if ($number === '' || empty($address['country_id'])) {
			return false;
		}

		$session = $this->registry->get('session');
		$db = $this->registry->get('db');
		if (!$db) {
			return false;
		}

		if (isset($session->data['vat_id_failed']) && $session->data['vat_id_failed']['number'] === $number &&
			$session->data['vat_id_failed']['country_id'] == $address['country_id'] && $session->data['vat_id_failed']['time'] >= time() - 300) {
			return false;
		}

		$query = $db->query("SELECT iso_code_2 FROM `" . DB_PREFIX . "country` WHERE country_id = '" . (int)$address['country_id'] . "'");
		if (!$query->num_rows) {
			return false;
		}

		$this->validate($address, $query->row['iso_code_2']);
		return $this->verified($address);
	}

	public function exemptRate($rate_id) {
		$session = $this->registry->get('session');
		$config = $this->registry->get('config');
		$cart = $this->registry->get('cart');
		if (!$cart || !in_array((int)$rate_id, array_map('intval', $this->settings['tax_rate_ids']), true) ||
			empty($session->data['payment_address'])) {
			return false;
		}
		$address = $session->data['payment_address'];
		if (empty($address['country_id']) || $address['country_id'] == $config->get('config_country_id')) {
			return false;
		}
		if ($cart->hasShipping() && (empty($session->data['shipping_address']['country_id']) ||
			$session->data['shipping_address']['country_id'] != $address['country_id'])) {
			return false;
		}
		return $this->ensureVerified($address);
	}
}
