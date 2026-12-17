<?php
// field_id: ID of the address custom field holding the VAT ID (custom_field_id). 0 = auto-detect the first enabled
// text address field whose name contains VAT, USt or Umsatzsteuer.
// tax_rate_ids: oc_tax_rate.tax_rate_id values that are VAT and are removed for a verified VAT ID.
return array(
	'field_id' => 0,
	'tax_rate_ids' => array(
		88, 89, 90, 91, 92, 93, 94, 95, 96, 97, 98, 99, 100,
		101, 102, 103, 104, 105, 106, 107, 108, 109, 110
	)
);
