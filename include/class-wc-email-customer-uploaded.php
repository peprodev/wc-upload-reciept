<?php
/*
 * @Author: AmirhpCom <https://amirhp.com>
 * @Last modified by: AmirhpCom <its@amirhp.com>
 */

if (!defined("ABSPATH")) exit;
if (!class_exists("WC_peproDev_Receipt_Email")) return;

class WC_peproDev_UploadReceipt_Customer extends WC_peproDev_Receipt_Email {
  public function __construct() {
    $this->id             = "wc_peprodev_customer_receipt_uploaded";
    $this->customer_email = true;
    $this->title          = __("Uploaded Receipt to Customer", "receipt-upload");
    $this->description    = __("An email sent to the customer when a receipt is uploaded.", "receipt-upload");
    $this->template_html  = "customer-uploaded-receipt-template.php";
    $this->template_plain = "customer-uploaded-receipt-template-plain.php";
    parent::__construct();
  }
  public function get_default_heading() {
    return __("Receipt Uploaded", "receipt-upload");
  }
  public function get_default_subject() {
    // translators: %s: site title placeholder
    return sprintf(_x("[%s] Receipt Uploaded", "receipt-uploaded-customer-subject", "receipt-upload"), "{blogname}");
  }
}
