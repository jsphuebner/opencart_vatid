<?php
class ModelExtensionModuleVatId extends Model {
	// Returns false when acceptable, otherwise array('field' => error key, 'message' => text).
	public function validate($address, $field_error = true) {
		require_once DIR_SYSTEM . 'library/vat_id.php';
		$this->load->model('localisation/country');
		$country = isset($address['country_id']) ? $this->model_localisation_country->getCountry($address['country_id']) : false;
		$vat = new VatId($this->registry);
		$error = $vat->validate($address, $country ? $country['iso_code_2'] : '');

		if (!$error) {
			return false;
		}

		$this->load->language('extension/module/vat_id');

		return array(
			'field'   => ($field_error && $vat->fieldId()) ? 'custom_field' . $vat->fieldId() : 'warning',
			'message' => $this->language->get($error)
		);
	}
}
