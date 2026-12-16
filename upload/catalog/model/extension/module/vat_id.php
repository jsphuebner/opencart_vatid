<?php
class ModelExtensionModuleVatId extends Model {
	public function validate($address) {
		require_once DIR_SYSTEM . 'library/vat_id.php';
		$this->load->model('localisation/country');
		$country = isset($address['country_id']) ? $this->model_localisation_country->getCountry($address['country_id']) : false;
		$vat = new VatId($this->registry);
		return $vat->validate($address, $country ? $country['iso_code_2'] : '');
	}
}
