# OpenCart EU VAT ID verification

This OCMOD extension targets the standard OpenCart 3.0.3.8 checkout. It checks an optional billing-address custom field using the European Commission's VIES service. An invalid number or a service error stops checkout with a message, so the customer can correct or remove the number. A successful check is kept in the checkout session for 24 hours.

## Installation

1. Create a **text**, **address** custom field for the VAT ID under Customers → Custom Fields, and enable it for the appropriate customer groups. Note its numeric ID if its name does not contain VAT, USt or Umsatzsteuer. Leave it optional if customers without a VAT ID should be able to check out.
2. Edit `upload/system/config/vat_id.php`: set `field_id` to that ID (the default `0` auto-detects an enabled text address field whose name contains VAT, USt or Umsatzsteuer), and list the OpenCart **tax rate IDs** representing VAT in `tax_rate_ids`. The default list contains all 23 VAT rates (IDs 88-110) of the original shop; replace it with your own VAT rate IDs (find them in `oc_tax_rate` or via `tax_rate_id=` in the tax rate edit URL). Do not list non-VAT taxes. Make sure the store country in Settings is correct.
3. Zip `install.xml` and the `upload` directory at the root of an archive named, for example, `vat_id.ocmod.zip`. Upload it using Extensions → Installer, then refresh Extensions → Modifications. Check the modification log for errors.
4. Ensure PHP cURL is installed and the server can reach `https://ec.europa.eu` over HTTPS. Test guest, registration and existing-address checkouts with the store's tax configuration.

The number must include its country prefix and match the billing country (use `EL` for Greece; `XI` is accepted for Northern Ireland). Tax is removed only for configured rates when the billing country differs from the store country and, for shipped orders, the shipping country matches the billing country. OpenCart calculates the product tax, tax totals and order total normally with those rates excluded; no existing orders are changed.

VIES checks VAT registration, not customer identity or the legal eligibility of a particular supply. The merchant must confirm the tax rules, delivery evidence and record-keeping requirements for their business. This extension does not perform a qualified name/address check or retain official validation evidence. It is not designed for custom checkout implementations, admin/API-created orders, or OpenCart 2 or 4.

The exemption itself no longer depends on the checkout hooks: when the tax is calculated for a foreign billing address with a VAT ID, the number is verified on demand (a failed check is not repeated for 5 minutes). Failures to reach VIES are written to the OpenCart error log.

## Troubleshooting

If tax is not removed: refresh Extensions → Modifications and check the log; confirm `field_id` points at the field used at checkout; check that the shipping country equals the billing country (for shippable orders) and differs from the store country; and verify the VAT rate IDs of the tax class used by the products are listed in `tax_rate_ids`. Re-enter the billing address after changing settings, because the verification is kept in the checkout session.

If an invalid VAT ID produces no error message at all, the checkout hooks were not applied: open Extensions → Modifications → Clear/Log (the OCMOD log) and search for `NOT FOUND`, which names the file/operation that another modification or a custom one-page checkout has changed. Custom checkout extensions that replace `checkout/guest`, `checkout/register` or `checkout/payment_address` bypass the hooks; the tax exemption still works through the tax library, but the error message needs an equivalent call to `model_extension_module_vat_id->validate()` in that checkout.
