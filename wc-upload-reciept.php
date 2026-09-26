<?php
/*
Plugin Name: PeproDev WooCommerce Receipt Uploader
Description: Upload Receipt for Any Payment method in WooCommerce. Customers will Upload the receipt (image/pdf) and Shop Managers will approve/reject it manually
Contributors: peprodev, amirhpcom, blackswanlab
Tags: WooCommerce, Upload Receipt, eCommerce solution
Author: Pepro Dev. Group
Developer: amirhp.com
Developer URI: https://amirhp.com
Author URI: https://pepro.dev/
Plugin URI: https://pepro.dev/receipt-upload
Version: 2.10.0
Stable tag: 2.10.0
Requires at least: 5.0
Tested up to: 6.7
Requires PHP: 5.6
WC requires at least: 4.0
WC tested up to: 9.7.1
Text Domain: receipt-upload
Domain Path: /languages
Copyright: (c) Pepro Dev. Group, All rights reserved.
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * @Last modified by: amirhp-com <its@amirhp.com>
 * @Last modified time: 2025/03/31 11:43:54
*/

use Automattic\WooCommerce\Utilities\OrderUtil;
use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;

defined("ABSPATH") or die("<h2>Unauthorized Access!</h2><hr><small>PeproDev WooCommerce Receipt Uploader :: Developed by Pepro Dev. Group (<a href='https://pepro.dev/'>https://pepro.dev/</a>)</small>");

if (!class_exists("peproDev_UploadReceiptWC")) {
  class peproDev_UploadReceiptWC {
    public $td = "receipt-upload";
    public $version = "2.10.0";
    public $db_slug = "wcuploadrcp";
    public $url;
    public $title;
    public $title_w;
    private $plugin_dir;
    private $folder_name;
    private $assets_url;
    private $status_order_placed;
    private $status_receipt_awaiting_upload;
    private $status_receipt_awaiting_approval;
    private $status_receipt_rejected;
    private $status_receipt_approved;
    private $html_before;
    private $html_after;
    private $defaultImg;
    public function __construct() {
      $this->plugin_dir                       = plugin_dir_path(__FILE__);
      $this->assets_url                       = plugins_url("/assets/", __FILE__);
      $this->url                              = admin_url("admin.php?page=wc-settings&tab=checkout&section=upload_receipt");
      $this->title                            = 'WooCommerce Upload Receipt';
      $this->title_w                          = sprintf('%2$s ver. %1$s', $this->version, $this->title);
      $this->folder_name                      = apply_filters("pepro_upload_receipt_folder_name", "receipt_upload");
      $this->status_order_placed              = get_option("peprobacsru_auto_change_status", "none");
      $this->status_receipt_awaiting_upload   = get_option("peprobacsru_status_on_receipt_awaiting_upload", "none");
      $this->status_receipt_awaiting_approval = get_option("peprobacsru_status_on_receipt_awaiting_approval", "none");
      $this->status_receipt_rejected          = get_option("peprobacsru_status_on_receipt_rejected", "none");
      $this->status_receipt_approved          = get_option("peprobacsru_status_on_receipt_approved", "none");
      $this->html_before                      = get_option("peprobacsru_html_before_form", "");
      $this->html_after                       = get_option("peprobacsru_html_after_form", "");
      $this->defaultImg                       = "{$this->assets_url}backend/images/NoImageLarge.png";
      define("PEPRODEV_RECEIPT_UPLOAD_EMAIL_PATH", plugin_dir_path(__FILE__));
      add_action("init", array($this, "init_plugin"));
      add_filter("woocommerce_email_classes", array($this, "register_email"), 1, 1);
      add_action("woocommerce_receipt_uploaded_notification", array($this, "trigger_receipt_uploaded_notification"));
      add_action("woocommerce_receipt_approved_notification", array($this, "trigger_receipt_approved_notification"));
      add_action("woocommerce_receipt_rejected_notification", array($this, "trigger_receipt_rejected_notification"));
      add_action("woocommerce_receipt_await_upload_notification", array($this, "trigger_receipt_await_upload_notification"));
      add_filter("wc_order_statuses", array($this, "add_wc_order_statuses"), 10000, 1);
      add_action("plugin_row_meta", array($this, "plugin_row_meta"), 10, 4);
      add_filter("plugin_action_links", array($this, "plugin_action_links"), 10, 2);
      /**
      * add compatibility with new woocommerce hpos
      */
      add_action("before_woocommerce_init", function(){
        if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
          \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        }
      });
    }
    public function init_plugin() {
      load_plugin_textdomain("receipt-upload", false, dirname(plugin_basename(__FILE__)) . "/languages/");
      $this->add_wc_prebuy_status();
      add_action("admin_init", array($this, "admin_init"));
      add_action("pre_get_posts", array($this, "media_custom_filter"));
      add_action("admin_enqueue_scripts", array($this, "enqueue_admin_script"));
      add_filter("manage_upload_columns", array($this, "add_column_upload_receipt"));
      add_action("manage_media_custom_column", array($this, "column_upload_receipt"), 10, 2);
      add_action("woocommerce_thankyou", array($this, "woocommerce_thankyou"), -1);
      add_action("woocommerce_order_details_before_order_table", array($this, "order_details_before_order_table"), -1000);
      add_action("add_meta_boxes", array($this, "receipt_upload_add_meta_box"));
      add_action("admin_menu", array($this, "admin_menu"), 1000);

      if ( class_exists("\Automattic\WooCommerce\Utilities\OrderUtil") && OrderUtil::custom_orders_table_usage_is_enabled()) {
        // HPOS usage is enabled.
        add_filter("manage_woocommerce_page_wc-orders_columns", array($this, "column_header"));
        add_action("manage_woocommerce_page_wc-orders_custom_column", array($this, "column_content"), 20, 2);
        add_action("woocommerce_process_shop_order_meta", array($this, "receipt_upload_save"));
      } else {
        // Traditional CPT-based orders are in use.
        add_filter("manage_edit-shop_order_columns", array($this, "column_header"));
        add_action("manage_shop_order_posts_custom_column", array($this, "column_content"), 20, 2);
        add_action("save_post", array($this, "receipt_upload_save"));
      }

      add_filter("woocommerce_get_sections_checkout", array($this, "add_wc_section"));
      add_filter("woocommerce_get_settings_checkout", array($this, "add_wc_settings"), 10, 2);
      add_filter("woocommerce_valid_order_statuses_for_payment", array($this, "valid_order_statuses_for_payment"), 10, 2);
      add_action("admin_enqueue_scripts", array($this, "admin_enqueue_scripts"));
      add_shortcode("receipt-preview", array($this, "receipt_preview_shortcode"), 10, 2);
      add_shortcode("receipt-form", array($this, "receipt_form_shortcode"), 10, 2);
      add_action("wp_ajax_upload-payment-receipt", array($this, "handel_ajax_req"));
      add_action("wp_ajax_nopriv_upload-payment-receipt", array($this, "handel_ajax_req"));

      add_filter("wp_get_attachment_url", array($this, "filter_receipt_attachment_url"), 99, 2);
      add_filter("image_downsize", array($this, "filter_receipt_image_downsize"), 99, 3);
      add_filter("wp_calculate_image_srcset", array($this, "filter_receipt_image_srcset"), 99, 5);
      add_action("template_redirect", array($this, "block_receipt_attachment_page"));
      $this->maybe_serve_receipt();
    }
    public function add_column_upload_receipt($columns) {
      $columns['upload_receipt'] = __("Attached Order", $this->td);
      return $columns;
    }
    public function column_upload_receipt($column_name, $attachment_id) {
      if ("upload_receipt" == $column_name) {
        $filesize = filesize(get_attached_file($attachment_id));
        $meta = get_post_meta($attachment_id, "_attached_order", true);
        if (!empty($meta)) {
          $url = esc_url(add_query_arg(["receipt_attached" => sanitize_text_field($meta)]));
          echo "<a href='" . esc_attr($url) . "' title='" . esc_attr__("Filter Receipts uploaded to this Order", $this->td) . "'>#{$meta}</a> | " . size_format($filesize, 2);
        } else {
          echo size_format($filesize, 2);
        }
      }
    }
    public function enqueue_admin_script($hook) {
      if ("upload.php" != $hook) return;
      $url = add_query_arg(["receipt_attached" => "yes",]);
      $title = esc_attr__("Filter Receipts", $this->td);
      wp_register_script("upload_receipt-js", "", ["jquery"]);
      wp_enqueue_script("upload_receipt-js");
      wp_add_inline_script('upload_receipt-js', "(function ($) {
        $(document).ready(function () {
          $('.filter-items .actions').append('<a class=\"button button-secondary\" href=\"".esc_attr(esc_url($url))."\">$title</a>');
        });
      })(jQuery);
      ");
    }
    public function media_custom_filter($wp_query_obj) {
      if (isset($_GET['receipt_attached']) && !empty($_GET['receipt_attached'])) {
        if ("yes" == $_GET['receipt_attached']) {
          $meta_query = array(array(
            "key"     => "_attached_order",
            "compare" => "NOT EMPTY",
          ));
        } else {
          $meta_query = array(array(
            "key"     => "_attached_order",
            "value"   => sanitize_text_field($_GET['receipt_attached']),
            "compare" => "=",
          ));
        }
        $wp_query_obj->set("meta_query", $meta_query);
        $wp_query_obj->set("orderby", "meta_value_num");
        $wp_query_obj->set("order", "ASC");
        return $wp_query_obj;
      }
    }
    public function plugin_row_meta($links_array, $plugin_file_name, $plugin_data, $status) {
      if (strpos($plugin_file_name, basename(__FILE__))) {
        $links_array[] = "<a href='mailto:support+ReceiptUploader@pepro.dev?subject=PeproDev WooCommerce Receipt Uploader'>" . __("Support", $this->td) . "</a>";
      }
      return $links_array;
    }
    public function plugin_action_links($actions, $plugin_file) {
      if (plugin_basename(__FILE__) == $plugin_file) {
        $actions["{$this->db_slug}_1"] = "<a href='$this->url'>" . __("Setting", $this->td) . "</a>";
        $actions["{$this->db_slug}_2"] = "<a href='" . admin_url("admin.php?page=wc-settings&tab=email") . "'>" . __("WC Emails", $this->td) . "</a>";
      }
      return $actions;
    }
    public function valid_order_statuses_for_payment($status) {
      $status[] = "receipt-upload";
      $status[] = "receipt-approval";
      $status[] = "receipt-rejected";
      return $status;
    }
    public function trigger_receipt_uploaded_notification($order_id) {
      global $woocommerce;
      if (function_exists('WC')) {
        $mailer   = WC()->mailer();
        $WC_Email = new WC_Email();
        if (class_exists('WC_peproDev_UploadReceipt_Customer')) {
          (new \WC_peproDev_UploadReceipt_Customer)->trigger($order_id);
        }
        if (class_exists('WC_peproDev_UploadReceipt_Admin')) {
          (new \WC_peproDev_UploadReceipt_Admin)->trigger($order_id);
        }
      }
    }
    public function trigger_receipt_approved_notification($order_id) {
      global $woocommerce;
      if (function_exists('WC')) {
        $mailer   = WC()->mailer();
        $WC_Email = new WC_Email();
        if (class_exists('WC_peproDev_ApprovedReceipt_Customer')) {
          (new \WC_peproDev_ApprovedReceipt_Customer)->trigger($order_id);
        }
        if (class_exists('WC_peproDev_ApprovedReceipt_Admin')) {
          (new \WC_peproDev_ApprovedReceipt_Admin)->trigger($order_id);
        }
      }
    }
    public function trigger_receipt_rejected_notification($order_id) {
      global $woocommerce;
      if (function_exists('WC')) {
        $mailer   = WC()->mailer();
        $WC_Email = new WC_Email();
        if (class_exists('WC_peproDev_RejectedReceipt_Customer')) {
          (new \WC_peproDev_RejectedReceipt_Customer)->trigger($order_id);
        }
        if (class_exists('WC_peproDev_RejectedReceipt_Admin')) {
          (new \WC_peproDev_RejectedReceipt_Admin)->trigger($order_id);
        }
      }
    }
    public function trigger_receipt_await_upload_notification($order_id) {
      global $woocommerce;
      if (function_exists('WC')) {
        $mailer   = WC()->mailer();
        $WC_Email = new WC_Email();
        if (class_exists('WC_peproDev_UploadReceipt_Customer')) {
          (new \WC_peproDev_UploadReceipt_Customer)->trigger($order_id);
        }
        if (class_exists('WC_peproDev_UploadReceipt_Admin')) {
          (new \WC_peproDev_UploadReceipt_Admin)->trigger($order_id);
        }
      }
    }
    public function receipt_preview_shortcode($atts = array(), $content = "") {
      global $post;
      $atts = extract(shortcode_atts(array("order_id" => "", "email" => ""), $atts));
      if (empty($order_id)) $order_id = $post->ID;
      $is_email = "yes" == strtolower($email) ? true : false;
      $order_id = (int) sanitize_text_field($order_id);
      $order = wc_get_order($order_id);
      if (!$order) return sprintf(__("Wrong ORDER_ID, Order #%s not found!", $this->td), $order_id);
      ob_start();
      if ($this->is_payment_method_allowed($order->get_payment_method())) {
        if ($is_email) {
          echo "<br>";
        }
        $attachment_id = $order->get_meta('receipt_uploaded_attachment_id', true);
        if (!$attachment_id) { $attachment_id = $order->get_meta('receipt_uplaoded_attachment_id', true); }
        $status = $order->get_meta('receipt_upload_status', true);
        $url = $this->defaultImg;
        $date_uploaded = $order->get_meta('receipt_upload_date_uploaded', true);
        $noteadded = $order->get_meta('receipt_upload_admin_note', true);

        if (!empty($attachment_id)) {
          $url = wp_get_attachment_image_src($attachment_id, 'thumbnail');
          $url = $url ? $url[0] : "";
        }
        if (!empty($attachment_id)) {
          echo "<p><img src='" . $this->generate_secure_preview_src($attachment_id, $order, $is_email) . "' class='receipt-preview $status' alt='thumbnail' /></p>";
        } else {
          echo "<p><img src='$this->defaultImg' class='receipt-preview $status' alt='thumbnail' /></p>";
        }
        if ("approved" != $status && "pending" != $status) {
          echo "<p><a href=\"" . $order->get_view_order_url() . "#upload_receipt\" target='_blank'>" . __("View Order Details", $this->td) . "</a></p>";
        }
        if ($date_uploaded && !empty($date_uploaded)) {
          echo "<p>" . __("Date Uploaded: ", $this->td) . "<bdi dir='ltr'>" . date_i18n("Y-m-d l H:i:s", strtotime($date_uploaded)) . "</bdi></p>";
        }
        if ($noteadded and ("approved" === $status or "rejected" === $status)) {
          echo "<p>" . __("Admin Note: ", $this->td) . "<span>" . nl2br($noteadded) . "</span></p>";
        }
        if ($is_email) {
          echo "<br>";
        }
      }
      $htmloutput = ob_get_contents();
      ob_end_clean();
      return $htmloutput;
    }
    public function receipt_form_shortcode($atts = array(), $content = "") {
      global $post, $wp;
      $atts = extract(shortcode_atts(array("order_id" => "", "email" => "",), $atts));
      $is_email = "yes" == strtolower($email) ? true : false;
      if (empty($order_id) && isset($wp->query_vars['order-received'])) {
        $order_id = absint($wp->query_vars['order-received']);
      }
      if (empty($order_id)) $order_id = $post->ID;

      $order_id = (int) sanitize_text_field($order_id);
      $order = wc_get_order($order_id);
      if (!$order) return sprintf(__("Wrong ORDER_ID, Order #%s not found!", $this->td), $order_id);
      $order_key = $this->get_request_order_key();
      if (!$this->can_access_order($order, $order_key)) return "";
      ob_start();
      if ($this->is_payment_method_allowed($order->get_payment_method())) {
        ?>
        <div class="peprodev_woocommerce_receipt_uploader shortcode_wrapper">
          <?php
          $attachment_id = $this->get_meta('receipt_uploaded_attachment_id', $order->get_id());
          if (!$attachment_id) {
            $attachment_id = $this->get_meta('receipt_uplaoded_attachment_id', $order->get_id());
          }
          $status        = $this->get_meta('receipt_upload_status', $order->get_id());
          $status_text   = $this->get_status($status);
          wp_enqueue_style("upload-receipt.css",  "$this->assets_url/frontend/css/wc-receipt.css", array(), time());
          wp_register_script("upload-receipt.js", "$this->assets_url/frontend/js/upload-receipt.js", array("jquery"), time());
          wp_localize_script("upload-receipt.js", "_upload_receipt", array(
            "ajax_url"      => admin_url("admin-ajax.php"),
            "order_id"      => $order->get_id(),
            "order_key"     => $order_key,
            "max_size"      => $this->_allowed_file_size(),
            // translators: ## is file size in MB
            "max_alert"     => _x("Error! File size should be less than ## MB", "js-translate", $this->td),
            "loading"       => _x("Please wait ...", "js-translate", $this->td),
            "precent"       => _x('Please wait, Uploading ## % ...', "js-translate", $this->td),
            "done"          => _x('Uploading Done Successfully', "js-translate", $this->td),
            "select_file"   => _x("Error! You should choose a file first.", "js-translate", $this->td),
            "redirect_url"  => get_option("peprobacsru_redirect_after_upload", ""),
            "unknown_error" => _x("Unknown Server Error Occured! Try again.", "js-translate", $this->td),
          ));
          wp_enqueue_script("upload-receipt.js");
          echo "<h2 class='woocommerce-order-details__title upload_receipt'>" . __("Upload receipt", $this->td) . "</h2>";
          echo $is_email ? "" : do_shortcode($this->html_before);
          ?>
          <table class="woocommerce-table woocommerce-table--upload-receipt upload_receipt" style="width: 100%;background: #f5f5f5;position: relative;">
            <tbody>
              <tr>
                <th scope="row"><?= __("Current receipt: ", $this->td); ?></th>
                <td class="receipt-img-preview">
                  <?php
                  if (!empty($attachment_id)) {
                    echo "<img src='" . $this->generate_secure_preview_src($attachment_id, $order, $is_email) . "' title='$status_text' class='receipt-preview $status' alt='thumbnail' />";
                  } else {
                    echo "<img src='$this->defaultImg' title='$status_text' class='receipt-preview $status' alt='thumbnail' />";
                  }
                  echo "<p class='receipt-status $status'>" . $status_text . "</p>";
                  ?>
                </td>
              </tr>
              <?php
              if ("approved" != $status && "pending" != $status) {
              ?>
                <tr>
                  <th scope="row"><?= __("Upload Receipt: ", $this->td); ?></th>
                  <td class="receipt-img-upload">
                    <form id="uploadreceiptfileimage" enctype="multipart/form-data"><?php wp_nonce_field("{$this->db_slug}_upload_{$order->get_id()}", 'uniqnonce'); ?>
                      <div style="display: inline-block;">
                        <input type="file" id="receipt-file" name="upload" autocomplete="off" required accept="<?= implode(",", $this->_allowed_file_types_array()); ?>" style="width: auto;" />
                        <button class="start-upload button" type="button"><?= __("Upload Receipt", $this->td); ?></button>
                      </div>
                    </form>
                  </td>
                </tr>
              <?php
              }
              ?>
            </tbody>
            <tfoot>
              <?php
              $date_uploaded = $this->get_meta('receipt_upload_date_uploaded', $order->get_id());
              ?>
              <tr class="date-uploaded <?= ($date_uploaded && !empty($date_uploaded)) ? "show" : "hide"; ?>">
                <th scope="row"><?= __("Date Uploaded: ", $this->td); ?></th>
                <td class="receipt-upload-date">
                  <?php
                  if ($date_uploaded && !empty($date_uploaded)) {
                  ?>
                    <bdi dir="ltr"><?= date_i18n("Y-m-d l H:i:s", strtotime($date_uploaded)); ?></bdi>
                  <?php
                  }
                  ?>
                </td>
              </tr>
              <?php
              $noteadded = $this->get_meta('receipt_upload_admin_note', $order->get_id());
              if ($noteadded and ("approved" === $status or "rejected" === $status)) {
              ?>
                <tr>
                  <th scope="row"><?= __("Admin Note: ", $this->td); ?></th>
                  <td class="receipt-admin-note"><span><?= nl2br($noteadded); ?></span></td>
                </tr>
              <?php
              }
              ?>
            </tfoot>
          </table>
          <?php
          echo $is_email ? "" : do_shortcode($this->html_after);
          ?>
        </div>
        <?php
      }
      $htmloutput = ob_get_contents();
      ob_end_clean();
      return $htmloutput;
    }
    public function generate_secure_preview_src($id = 0, $order = null, $email = false) {
      if (empty($id) || !$order || !is_a($order, "WC_Order")) return $this->defaultImg;
      return $this->get_receipt_url($id, $order->get_id(), "thumbnail");
    }
    public function get_receipt_token($attachment_id, $order_id) {
      return substr(hash_hmac("sha256", "receipt|" . absint($attachment_id) . "|" . absint($order_id), wp_salt("auth")), 0, 32);
    }
    public function get_receipt_url($attachment_id, $order_id, $size = "thumbnail") {
      return add_query_arg(array(
        "pepro_receipt" => absint($attachment_id),
        "receipt_order" => absint($order_id),
        "receipt_size"  => "full" === $size ? "full" : "thumbnail",
        "receipt_token" => $this->get_receipt_token($attachment_id, $order_id),
      ), home_url("/"));
    }
    public function current_user_can_manage_receipts() {
      return current_user_can("manage_woocommerce") || current_user_can("edit_shop_orders");
    }
    public function attachment_belongs_to_order($attachment_id, $order) {
      $attachment_id = absint($attachment_id);
      if (!$attachment_id || !$order) return false;
      if ((int) get_post_meta($attachment_id, "_attached_order", true) === (int) $order->get_id()) return true;
      $current = $order->get_meta("receipt_uploaded_attachment_id", true);
      if (!$current) $current = $order->get_meta("receipt_uplaoded_attachment_id", true);
      return (int) $current === $attachment_id;
    }
    public function maybe_serve_receipt() {
      if (empty($_GET["pepro_receipt"])) return;
      $attachment_id = absint($_GET["pepro_receipt"]);
      $order_id      = isset($_GET["receipt_order"]) ? absint($_GET["receipt_order"]) : 0;
      $token         = isset($_GET["receipt_token"]) ? sanitize_text_field(wp_unslash($_GET["receipt_token"])) : "";
      $size          = isset($_GET["receipt_size"]) && "full" === $_GET["receipt_size"] ? "full" : "thumbnail";
      $order         = $order_id ? wc_get_order($order_id) : false;
      if (!$attachment_id || !$order || !hash_equals($this->get_receipt_token($attachment_id, $order_id), $token) || !$this->attachment_belongs_to_order($attachment_id, $order)) {
        wp_die(esc_html__("Unauthorized Access!", $this->td), 403);
      }
      $file = get_attached_file($attachment_id);
      if ("thumbnail" === $size) {
        $thumb = image_get_intermediate_size($attachment_id, "thumbnail");
        if ($thumb && !empty($thumb["path"])) {
          $uploads = wp_get_upload_dir();
          $file = path_join($uploads["basedir"], $thumb["path"]);
        } elseif (!wp_attachment_is_image($attachment_id)) {
          wp_safe_redirect($this->defaultImg);
          exit;
        }
      }
      $filetype = wp_check_filetype((string) $file);
      if (!$file || !file_exists($file) || !in_array($filetype["type"], $this->get_safe_mimes(), true)) {
        wp_die(esc_html__("File not found!", $this->td), 404);
      }
      require_once ABSPATH . "wp-admin/includes/class-wp-filesystem-base.php";
      require_once ABSPATH . "wp-admin/includes/class-wp-filesystem-direct.php";
      $filesystem = new WP_Filesystem_Direct(null);
      $content    = $filesystem->get_contents($file);
      if (false === $content) wp_die(esc_html__("File not found!", $this->td), 404);
      nocache_headers();
      header("Content-Type: " . $filetype["type"]);
      header("Content-Length: " . strlen($content));
      header("Content-Disposition: inline; filename=\"" . sanitize_file_name(wp_basename($file)) . "\"");
      header("X-Content-Type-Options: nosniff");
      header("X-Robots-Tag: noindex, nofollow");
      echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary file output.
      exit;
    }
    public function get_receipt_order_id($attachment_id) {
      return (int) get_post_meta($attachment_id, "_attached_order", true);
    }
    public function filter_receipt_attachment_url($url, $attachment_id) {
      $order_id = $this->get_receipt_order_id($attachment_id);
      if (!$order_id) return $url;
      return $this->current_user_can_manage_receipts() ? $this->get_receipt_url($attachment_id, $order_id, "full") : $this->defaultImg;
    }
    public function filter_receipt_image_downsize($downsize, $attachment_id, $size) {
      $order_id = $this->get_receipt_order_id($attachment_id);
      if (!$order_id) return $downsize;
      if (!$this->current_user_can_manage_receipts()) return array($this->defaultImg, 150, 150, false);
      $meta  = wp_get_attachment_metadata($attachment_id);
      $thumb = "full" !== $size ? image_get_intermediate_size($attachment_id, $size) : false;
      if ($thumb) return array($this->get_receipt_url($attachment_id, $order_id, "thumbnail"), $thumb["width"], $thumb["height"], true);
      $width  = !empty($meta["width"]) ? $meta["width"] : 150;
      $height = !empty($meta["height"]) ? $meta["height"] : 150;
      return array($this->get_receipt_url($attachment_id, $order_id, "full"), $width, $height, false);
    }
    public function filter_receipt_image_srcset($sources, $size_array, $image_src, $image_meta, $attachment_id) {
      return $this->get_receipt_order_id($attachment_id) ? false : $sources;
    }
    public function block_receipt_attachment_page() {
      if (!is_attachment() || !$this->get_receipt_order_id(get_queried_object_id()) || $this->current_user_can_manage_receipts()) return;
      global $wp_query;
      $wp_query->set_404();
      status_header(404);
      nocache_headers();
    }
    public function admin_menu() {
      add_submenu_page("woocommerce", $this->title, __("Upload Receipt", $this->td), "manage_options", $this->url);
      $v230 = get_option("peprobacsru_allowed_gatewawys", null);
      if ($v230 !== "" && $v230 !== null && !empty($v230)) {
        update_option("peprobacsru_allowed_gateways", $v230);
        delete_option("peprobacsru_allowed_gatewawys");
      }
    }
    public function register_email($emails) {
      require_once "{$this->plugin_dir}/include/class-wc-email-admin-uploaded.php";
      $emails['WC_peproDev_UploadReceipt_Admin'] = new WC_peproDev_UploadReceipt_Admin;

      require_once "{$this->plugin_dir}/include/class-wc-email-admin-approved.php";
      $emails['WC_peproDev_ApprovedReceipt_Admin'] = new WC_peproDev_ApprovedReceipt_Admin;

      require_once "{$this->plugin_dir}/include/class-wc-email-admin-rejected.php";
      $emails['WC_peproDev_RejectedReceipt_Admin'] = new WC_peproDev_RejectedReceipt_Admin;

      require_once "{$this->plugin_dir}/include/class-wc-email-customer-uploaded.php";
      $emails['WC_peproDev_UploadReceipt_Customer'] = new WC_peproDev_UploadReceipt_Customer;

      require_once "{$this->plugin_dir}/include/class-wc-email-customer-approved.php";
      $emails['WC_peproDev_ApprovedReceipt_Customer'] = new WC_peproDev_ApprovedReceipt_Customer;

      require_once "{$this->plugin_dir}/include/class-wc-email-customer-rejected.php";
      $emails['WC_peproDev_RejectedReceipt_Customer'] = new WC_peproDev_RejectedReceipt_Customer;

      return $emails;
    }
    public function add_wc_section($sections) {
      $sections['upload_receipt'] = __("Upload Receipt", $this->td);
      return $sections;
    }
    public function get_wc_gateways() {
      $all_gateways = WC()->payment_gateways->payment_gateways();
      $gateways     = array();
      foreach ($all_gateways as $gateway_id => $gateway)
        $gateways[$gateway_id] = wp_kses_post($gateway->method_title);
      return $gateways;
    }
    public function add_wc_settings($settings, $current_section) {
      if ('upload_receipt' === $current_section) {
        $order_statuses = array("none" => __("Disabled (do nothing)", $this->td),);
        if (function_exists("wc_get_order_statuses")) {
          $standard = wc_get_order_statuses();
          if (is_array($standard)) {
            $order_statuses = array_merge($order_statuses, $standard);
          }
        }
        return array(
          array(
            'type'  => 'title',
            'id'    => 'upload_receipt_settings_section',
            'title' => "",
            'desc'  => "<h3>" . __("PeproDev WooCommerce Receipt Uploader", $this->td) . "</h3>"
          ),
          array(
            'title'             => __("Payment methods", $this->td),
            'desc_tip'          => __("Select Payment methods you wish to activate receipt uploading feature", $this->td),
            'id'                => 'peprobacsru_allowed_gateways',
            'default'           => 'bacs',
            'type'              => 'multiselect',
            'class'             => 'wc-enhanced-select',
            'css'               => 'min-width: 400px;',
            'options'           => $this->get_wc_gateways(),
            'custom_attributes' => array(
              'multiple'        => 'multiple',
            ),
          ),
          array(
            'type'     => 'multiselect',
            'class'    => "wc-enhanced-select",
            'id'       => 'peprobacsru_show_on_statuses',
            'title'    => __("Show on Statuses", $this->td),
            'desc_tip' => __("Select Statues you wish to show Upload Receipt form", $this->td),
            'default'  => array("wc-pending", "wc-processing", "wc-receipt-upload", "wc-receipt-approval", "wc-receipt-rejected"),
            'options'  => $order_statuses,
          ),
          array(
            'type'              => 'textarea',
            'id'                => 'peprobacsru_allowed_file_types',
            'title'             => __("Allowed File MIME-Types", $this->td),
            'desc_tip'          => sprintf(__("Enter file MIME-Types per Each Line, e.g. add application/pdf to support uploading PDF files.<br>%s", $this->td), ""),
            'desc'              => "<a href='https://developer.mozilla.org/en-US/docs/Web/HTTP/Basics_of_HTTP/MIME_types/Common_types' target='_blank'>" . __("Learn more", $this->td) . "</a>",
            'default'           => "image/jpeg" . PHP_EOL . "image/png" . PHP_EOL . "application/pdf",
            'custom_attributes' => array(
              'dir'  => 'ltr',
              'lang' => 'en_US',
              'rows' => '5',
            ),
          ),
          array(
            'type'              => 'number',
            'id'                => 'peprobacsru_allowed_file_size',
            'title'             => __("Maximum file size (MB)", $this->td),
            'desc_tip'          => __("Maximum allowed uploading size in Megabytes (MB)", $this->td),
            'default'           => "4",
            'custom_attributes' => array(
              'dir'  => 'ltr',
              'lang' => 'en_US',
              'type' => 'number',
              'min'  => '1',
              'step' => '1',
            ),
          ),
          array(
            'type'              => 'text',
            'id'                => 'peprobacsru_redirect_after_upload',
            'title'             => __("Redirect After Upload", $this->td),
            'desc_tip'          => __("Redirect to given URL after Successful Upload, leave empty to disable", $this->td),
            'default'           => "",
            'custom_attributes' => array(
              'dir'  => 'ltr',
              'lang' => 'en_US',
              'type' => 'url',
            ),
          ),
          array(
            'type' => 'sectionend',
            'id'   => 'upload_receipt_1',
          ),
          array(
            'type'  => 'title',
            'id'    => 'peprobacsru_heading_1',
            'title' => __("Auto-Change Order Status", $this->td),
          ),

          array(
            'type'     => 'select',
            'id'       => 'peprobacsru_auto_change_status',
            'title'    => __("When Order Placed", $this->td),
            'desc_tip' => __("Auto-Change Order Status After Order Placed (this will overwrite default WooCommerce behavior)", $this->td),
            'default'  => "none",
            'options'  => $order_statuses,
          ),
          array(
            'type'     => 'select',
            'id'       => 'peprobacsru_status_on_receipt_awaiting_upload',
            'title'    => __("On Awaiting Receipt Upload", $this->td),
            'desc_tip' => __("Change Order Status when Order Awaits for Receipt Upload by Customer", $this->td),
            'default'  => "wc-receipt-upload",
            'options'  => $order_statuses,
          ),
          array(
            'type'     => 'select',
            'id'       => 'peprobacsru_status_on_receipt_awaiting_approval',
            'title'    => __("On Awaiting Receipt Approval", $this->td),
            'desc_tip' => __("Change Order Status when Receipt is Uploaded and Pending Approval by Admin", $this->td),
            'default'  => "wc-receipt-approval",
            'options'  => $order_statuses,
          ),
          array(
            'type'     => 'select',
            'id'       => 'peprobacsru_status_on_receipt_rejected',
            'title'    => __("On Receipt Rejected", $this->td),
            'desc_tip' => __("Change Order Status When Admin Rejected Receipt and Did not Approve it", $this->td),
            'default'  => "wc-receipt-rejected",
            'options'  => $order_statuses,
          ),
          array(
            'type'     => 'select',
            'id'       => 'peprobacsru_status_on_receipt_approved',
            'title'    => __("On Receipt Approved", $this->td),
            'desc_tip' => __("Change Order Status When Admin Approved Receipt", $this->td),
            'default'  => "none",
            'options'  => $order_statuses,
          ),
          array(
            'type'              => 'textarea',
            'id'                => 'peprobacsru_html_before_form',
            'title'             => __("Content Before Form (HTML)", $this->td),
            'desc_tip'          => __("Enter content to be shown Before Form (Accepts HTML and Shortcodes)", $this->td),
            'default'           => "",
            'custom_attributes' => array(
              "dir"  => "ltr",
              "lang" => "en_US",
              "rows" => "5",
            ),
            "css" => "width: 100%; min-height: 250px; font-family: Monospace;",
          ),
          array(
            'type'              => 'textarea',
            'id'                => 'peprobacsru_html_after_form',
            'title'             => __("Content After Form (HTML)", $this->td),
            'desc_tip'          => __("Enter content to be shown After Form (Accepts HTML and Shortcodes)", $this->td),
            'default'           => "",
            "custom_attributes" => array(
              "dir"  => "ltr",
              "lang" => "en_US",
              'rows' => "5",
            ),
            "css" => "width: 100%; min-height: 250px; font-family: Monospace;",
          ),
          array(
            'type' => 'sectionend',
            'id'   => 'upload_receipt_3',
          ),
          array(
            'type'  => 'title',
            'id'    => 'peprobacsru_heading_3',
            'title' => __("Miscellaneous", $this->td),
            'desc'  => "

            <h4>" . __("Shortcodes", $this->td) . "</h4>
            <table>
              <tr>
                <td><code>[receipt-preview order_id=15]</code></td>
                <td>" . __("Show Receipt Preview for Order ID #15", $this->td) . "</td>
              </tr>
              <tr>
                <td><code>[receipt-form order_id=15]</code></td>
                <td>" . __("Show Upload Receipt Form for Order ID #15", $this->td) . "</td>
              </tr>
            </table>
            <hr>

            <h4>" . __("Notification", $this->td) . "</h4>" .
              sprintf(
                __("Since version 1.9, We added new Emails in WooCommerce Setting to support sending notifications using built-in WooCommerce feature.<br>You can manage WooCommerce Emails %s, if you need to Customize Emails see %s.", $this->td),
                "<a href='" . admin_url("admin.php?page=wc-settings&tab=email") . "' target='_blank'>" . _x("here", "link", $this->td) . "</a>",
                "<a href='https://woocommerce.com/posts/how-to-customize-emails-in-woocommerce/' target='_blank'>" . _x("this guide", "link", $this->td) . "</a>"
              ) . "

            <hr>
            <h4>" . __("Useful Resources", $this->td) . "</h4>
            <a href='https://wordpress.org/support/plugin/pepro-bacs-receipt-upload-for-woocommerce/reviews/#new-post' target='_blank'>" . _x("Rate 5-star", "link", $this->td) . "</a>&nbsp;/&nbsp;" .
              "<a href='https://wordpress.org/plugins/pepro-bacs-receipt-upload-for-woocommerce/#developers' target='_blank'>" . _x("Changelog", "link", $this->td) . "</a>&nbsp;/&nbsp;" .
              "<a href='https://pepro.dev/' target='_blank'>" . _x("Developer Site", "link", $this->td) . "</a>&nbsp;/&nbsp;" .
              "<a href='https://github.com/peprodev/wc-upload-reciept' target='_blank'>" . _x("Contribute", "link", $this->td) . "</a>&nbsp;/&nbsp;" .
              "<a href='mailto:support@pepro.dev?subject={$this->title}' target='_blank'>" . _x("Report Bug", "link", $this->td) . "</a>"
          ),
          array(
            'type' => 'sectionend',
            'id'   => 'upload_receipt_4',
          ),
        );
      }
      return $settings;
    }
    public function admin_enqueue_scripts($hook) {
      if (isset($_GET["page"]) && "wc-settings" == $_GET["page"] && isset($_GET["section"]) && "upload_receipt" == $_GET["section"]) {
        $uid = uniqid($this->td);
        wp_register_style($uid, false);
        wp_enqueue_style($uid);
        wp_add_inline_style($uid, "#tiptip_content a{color: skyblue;}");
      }
      $uid = uniqid($this->td);
      wp_register_style($uid, false);
      wp_enqueue_style($uid);
      wp_add_inline_style($uid, ".wcuploadrcp.column-wcuploadrcp > * {border-radius: 2px;}");
    }
    public function column_header($columns) {
      $new_columns = array();
      foreach ($columns as $column_name => $column_info) {
        $new_columns[$column_name] = $column_info;
        if ('order_status' === $column_name) {
          $new_columns['wcuploadrcp'] = __('Payment Receipt', $this->td);
        }
      }
      if (!isset($new_columns['wcuploadrcp'])) {
        $new_columns['wcuploadrcp'] = __('Payment Receipt', $this->td);
      }
      return $new_columns;
    }
    public function column_content($column, $order_id) {
      global $post;
      if ('wcuploadrcp' !== $column) {
        return;
      }
      $order = wc_get_order($order_id);
      if ($this->is_payment_method_allowed($order->get_payment_method())) {
        echo '
        <style>
        .receipt-preview.approved {
          box-shadow: 0 0 0 3px green;
          width: 64px;
        }

        .receipt-preview.pending {
          box-shadow: 0 0 0 3px orange;
          width: 64px;
        }

        .receipt-preview.rejected {
          box-shadow: 0 0 0 3px red;
          width: 64px;
        }
        </style>
        ';
        $attachment_id = $this->get_meta('receipt_uploaded_attachment_id', $order->get_id());
        if (!$attachment_id) {
          $attachment_id = $this->get_meta('receipt_uplaoded_attachment_id', $order->get_id());
        }
        $status = $this->get_meta('receipt_upload_status', $order->get_id());
        $status_text = $this->get_status($status);
        $src = $this->defaultImg;
        $src_org = false;
        if ($attachment_id) {
          $src_org = wp_get_attachment_image_src($attachment_id, "thumbnail");
          $src = $src_org ? $src_org[0] : $this->defaultImg;
        }
        if ($src_org) {
          $full_url = wp_get_attachment_url($attachment_id);
          echo "<a href='" . esc_url($full_url) . "' target='_blank'>
                  <img src='" . esc_url($src) . "' class='receipt-preview $status' alt='" . esc_attr($status_text) . "' title='" . esc_attr($status_text) . "' />
                </a>";
        } else {
          echo "<span style='box-shadow: 0 0 0 3px #009fff;text-align: center;padding: 0.5rem;'>" . __("Awaiting Upload", $this->td) . "</span>";
        }
      } else {
        echo $order->get_payment_method_title();
      }
    }
    public function _allowed_file_types($file_mime) {
      $whitelisted_mimes = get_option("peprobacsru_allowed_file_types", "image/jpeg" . PHP_EOL . "image/png" . PHP_EOL . "image/bmp");
      $whitelisted_mimes = array_map("trim", explode("\n", $whitelisted_mimes));
      $allowed = in_array($file_mime, $whitelisted_mimes);
      return apply_filters("pepro_upload_receipt_allowed_file_mimes", $allowed);
    }
    public function get_safe_mimes() {
      return apply_filters("peprodev_uploadreceipt_safe_mimes", array("image/jpeg", "image/png", "image/gif", "image/webp", "image/bmp", "image/avif", "image/heic", "application/pdf"));
    }
    public function get_allowed_upload_mimes() {
      $allowed = array_intersect($this->_allowed_file_types_array(), $this->get_safe_mimes());
      $mimes   = array();
      foreach (wp_get_mime_types() as $ext => $mime) {
        if (in_array($mime, $allowed, true)) $mimes[$ext] = $mime;
      }
      return $mimes;
    }
    public function _allowed_file_types_array() {
      $mimes = get_option("peprobacsru_allowed_file_types", "image/jpeg" . PHP_EOL . "image/png" . PHP_EOL . "image/bmp");
      return array_map("trim", explode("\n", $mimes));
    }
    public function is_payment_method_allowed($method) {
      $gateways = (array) get_option("peprobacsru_allowed_gateways", "");
      foreach ($gateways as $key => $value) {
        if ($value == $method) return true;
      }
      return false;
    }
    public function _allowed_file_size() {
      $size = get_option("peprobacsru_allowed_file_size", 4);
      return apply_filters("pepro_upload_receipt_max_upload_size", $size);
    }
    public function get_meta($meta = "", $post_id = false) {
      global $post;
      if (!$post_id) $post_id = $post ? $post->ID : false;
      $order = wc_get_order( $post_id );
      if ($order) {
        $field = $order->get_meta($meta, true);
      }else{
        $field = get_post_meta($post_id, $meta, true);
      }
      if (!empty($field)) {
        return is_array($field) ? stripslashes_deep($field) : stripslashes(wp_kses_decode_entities($field));
      } else {
        return false;
      }
    }
    public function receipt_upload_add_meta_box() {
      $screen = class_exists( '\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController' ) && wc_get_container()->get( CustomOrdersTableController::class )->custom_orders_table_usage_is_enabled()
      ? wc_get_page_screen_id( 'shop-order' )
      : 'shop_order';
      add_meta_box('receipt_upload-receipt-upload', __('Upload Receipt', $this->td), array($this, 'receipt_upload_html'), $screen, 'side', 'high');
    }
    public function receipt_upload_html($post) {
      wp_nonce_field('_receipt_upload_nonce', 'receipt_upload_nonce');
      wp_enqueue_media();
      add_thickbox();
      wp_enqueue_style("wc-orders.css", "{$this->assets_url}/backend/css/wc-orders.css", array(), current_time("timestamp"));
      wp_enqueue_script("wc-orders.js", "{$this->assets_url}/backend/js/wc-orders.js", array("jquery"), current_time("timestamp"));
      $src = $this->defaultImg;
      if (OrderUtil::is_order($post, wc_get_order_types() ) && is_a($post, "WC_Order")) {
        $order_id = $post->get_id();
      }else{
        $order_id = isset($post->ID) ? $post->ID : $post;
      }
      $attachment_id = $this->get_meta('receipt_uploaded_attachment_id', $order_id);
      if (!$attachment_id) {
        $attachment_id = $this->get_meta('receipt_uplaoded_attachment_id', $order_id);
      }
      if ($attachment_id) {
        $src = wp_get_attachment_image_src($attachment_id, 'thumbnail');
        $src = $src ? $src[0] : $this->defaultImg;
      }
      ?>
      <div style="display: flex;flex-direction: column;width: 100%;">
        <img data-def="<?= $this->defaultImg; ?>" id="change_receipt_attachment_id" title="<?= esc_attr__("Click to change", $this->td); ?>" src="<?= $src ?>" style="width: 100%;min-height: 90px;border-radius: 4px;border: 1px solid #ccc;">
        <p class="hidden"><input title="<?= esc_attr__("Receipt Attachment ID", $this->td); ?>" type="text" name="receipt_uploaded_attachment_id" id="receipt_uploaded_attachment_id" value="<?= esc_attr($attachment_id); ?>"></p>
      </div>
      <p>
        <span><?php _e('Uploaded at:', $this->td); ?> <date><?= $this->get_meta('receipt_upload_date_uploaded', $order_id); ?></date></span>
      </p>
      <p>
        <a href="#" class="button button-secondary widebutton changefile"><span style="margin: 4px;" class="dashicons dashicons-format-image"></span> <?= esc_attr__("Change Receipt Image", $this->td); ?></a>
        <a href="#" class="button button-secondary widebutton removefile"><span style="margin: 4px;" class="dashicons dashicons-editor-unlink"></span> <?= esc_attr__("Unlink Receipt Image", $this->td); ?></a>
        <a href="#" class="button button-secondary widebutton changedate" id="receipt_upload_date_btn"><span style="margin: 4px;" class="dashicons dashicons-calendar-alt"></span> <?= esc_attr__("Change Upload Date", $this->td); ?></a>
      </p>
      <p>
        <input type="text" dir="ltr" style="display: none;" autocomplete="off" name="receipt_upload_date_uploaded" id="receipt_upload_date_uploaded" value="<?php echo $this->get_meta('receipt_upload_date_uploaded',$order_id); ?>">
      </p>
      <p>
        <label for="receipt_upload_status"><?php _e('Receipt Approval Status', $this->td); ?></label>
        <select autocomplete="off" id="receipt_upload_status" name="receipt_upload_status">
          <option value="upload" <?php selected($this->get_meta('receipt_upload_status', $order_id), "upload", 1); ?>><?= __("Awaiting Upload", $this->td) ?></option>
          <option value="pending" <?php selected($this->get_meta('receipt_upload_status', $order_id), "pending", 1); ?>><?= __("Pending", $this->td) ?></option>
          <option value="approved" <?php selected($this->get_meta('receipt_upload_status', $order_id), "approved", 1); ?>><?= __("Approved", $this->td) ?></option>
          <option value="rejected" <?php selected($this->get_meta('receipt_upload_status', $order_id), "rejected", 1); ?>><?= __("Rejected", $this->td) ?></option>
        </select>
      </p>
      <p>
        <label for="receipt_upload_admin_note"><?php _e('Admin Note', $this->td); ?></label>
        <textarea rows="5" autocomplete="off" name="receipt_upload_admin_note" id="receipt_upload_admin_note"><?php echo $this->get_meta('receipt_upload_admin_note',$order_id); ?></textarea>
      </p>
      <?php
      $all_previous = (array) get_attached_media("");
      if (!empty($all_previous)) {
        echo "<hr><p>" . __("Previously Uploaded Receipts", $this->td) . "</p>";
      }
      ?>
      <div class="prev-items-uploaded">
        <?php
        foreach ($all_previous as $attached) {
          $src = wp_get_attachment_image_src($attached->ID, 'thumbnail');
          $url = admin_url("upload.php?item={$attached->ID}");
          $src = isset($src[0]) ? $src[0] : $this->defaultImg;
          echo "<div class='prev-uploaded-item'>
                    <a href='$url' target='_blank'><img src='$src' width='75' /></a>
                    <a href='$src' target='_blank' class='button button-small' style='margin-top: 0.5rem;'><span class='dashicons dashicons-external' style='margin: 2px 0;'></span> " . __("View", $this->td) . "</a>
                </div>";
        }
        ?>
      </div>
      <p>
        <small style="text-align: end;display: block;">
          <a target="_blank" class="text-small" href="<?= esc_attr($this->url); ?>"><?= __("Change Upload Receipt Plugin Setting", $this->td); ?></a>
        </small>
      </p>
      <?php
    }
    public function receipt_upload_save($post_id) {
      if ( !isset($_POST["receipt_upload_nonce"]) || !wp_verify_nonce($_POST["receipt_upload_nonce"], '_receipt_upload_nonce') || !current_user_can('edit_post', $post_id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) ) return;
      $order = wc_get_order($post_id);
      if (!$order) return;
      if (isset($_POST['receipt_uploaded_attachment_id'])) {
        $order->update_meta_data("receipt_uploaded_attachment_id", sanitize_text_field($_POST['receipt_uploaded_attachment_id']));
      }
      if (isset($_POST['receipt_upload_date_uploaded'])) {
        $order->update_meta_data("receipt_upload_date_uploaded", sanitize_text_field($_POST['receipt_upload_date_uploaded']));
      }
      if (isset($_POST['receipt_upload_status'])) {
        do_action("peprodev_uploadreceipt_save_receipt", $post_id, $order, $_POST);
        $prev = $order->get_meta("receipt_upload_status", true);
        $new  = sanitize_text_field($_POST['receipt_upload_status']);
        do_action("peprodev_uploadreceipt_{$prev}_to_{$new}", $order->get_id(), $order, $_POST);
        $order->update_meta_data("receipt_upload_status", $new);
        if ($new !== $prev) {
          $order->update_meta_data("receipt_upload_last_change", current_time("Y-m-d H:i:s"));
          do_action("peprodev_uploadreceipt_receipt_status_changed", $order->get_id(), $order, $prev, $new);
        }
        if ("approved" == $new && $new != $prev) {
          if ("none" != $this->status_receipt_approved) {
            $order->update_status($this->status_receipt_approved, "<strong>Order Status Changed by PeproDev Upload Receipt</strong><br>");
          }
          do_action("woocommerce_receipt_approved_notification", $order->get_id());
          do_action("peprodev_uploadreceipt_receipt_approved", $order->get_id(), $order, $prev, $new);
        }
        if ("rejected" == $new && $new != $prev) {
          if ("none" != $this->status_receipt_rejected) {
            $order->update_status($this->status_receipt_rejected, "<strong>Order Status Changed by PeproDev Upload Receipt</strong><br>");
          }
          do_action("woocommerce_receipt_rejected_notification", $order->get_id());
          do_action("peprodev_uploadreceipt_receipt_rejected", $order->get_id(), $order, $prev, $new);
        }
        if ("upload" == $new && $new != $prev) {
          if ("none" != $this->status_receipt_awaiting_upload) {
            $order->update_status($this->status_receipt_awaiting_upload, "<strong>Order Status Changed by PeproDev Upload Receipt</strong><br>");
          }
          do_action("woocommerce_receipt_await_upload_notification", $order->get_id());
          do_action("peprodev_uploadreceipt_receipt_awaiting_upload", $order->get_id(), $order, $prev, $new);
        }
        if ("pending" == $new && $new != $prev) {
          if ("none" != $this->status_receipt_awaiting_approval) {
            $order->update_status($this->status_receipt_awaiting_approval, "<strong>Order Status Changed by PeproDev Upload Receipt</strong><br>");
          }
          do_action("woocommerce_receipt_pending_approval_notification", $order->get_id());
          do_action("peprodev_uploadreceipt_receipt_awaiting_approval", $order->get_id(), $order, $prev, $new);
        }
      }
      if (isset($_POST['receipt_upload_admin_note'])) {
        $order->update_meta_data("receipt_upload_admin_note", sanitize_text_field($_POST['receipt_upload_admin_note']));
        do_action("peprodev_uploadreceipt_receipt_attached_note", $order->get_id(), $order, $prev, $new);
      }
      $order->save();
    }
    public function get_status($status) {
      switch ($status) {
        case 'upload':
          return __("Awaiting Upload", $this->td);
          break;
        case 'pending':
          return __("Pending Approval", $this->td);
          break;
        case 'approved':
          return __("Receipt Approved", $this->td);
          break;
        case 'rejected':
          return __("Receipt Rejected", $this->td);
          break;
        default:
          return __("Unknown Status", $this->td);
          break;
      }
    }
    public function woocommerce_thankyou($order) {
      if (!$order) { return; }
      $order = wc_get_order($order);
      if ($this->is_payment_method_allowed($order->get_payment_method())) {
        $ran_before = $order->get_meta("receipt_upload_status", true);
        if ((!$ran_before || empty($ran_before)) && "yes" !== $ran_before) {
          $order->update_status($this->status_order_placed, "<strong>Order Status Changed by PeproDev Upload Receipt</strong><br>");
          $order->update_meta_data("receipt_upload_status", "upload");
          $order->update_meta_data("peprodev_uploadreceipt_action_run_once", "yes");
          $order->save();
          do_action("peprodev_uploadreceipt_order_placed", $order);
        }
      }
    }
    public function order_details_before_order_table($order) {
      $order = wc_get_order( $order );
      if (!$order) { return; }
      $order_id = $order->get_id();
      if ($order->has_status($this->get_show_on_statuses())) {
        echo do_shortcode("[receipt-form order_id=$order_id]");
      }
    }
    public function add_wc_prebuy_status() {
      register_post_status(
        "wc-receipt-upload",
        array(
          "label"                     => __("Awaiting Upload", $this->td),
          "public"                    => true,
          "exclude_from_search"       => false,
          "show_in_admin_all_list"    => true,
          "show_in_admin_status_list" => true,
          "label_count"               => _n_noop("Awaiting Receipt Upload (%s)", "Awaiting Receipts Upload (%s)", $this->td)
        )
      );
      register_post_status(
        "wc-receipt-approval",
        array(
          "label"                     => __("Awaiting Approval", $this->td),
          "public"                    => true,
          "exclude_from_search"       => false,
          "show_in_admin_all_list"    => true,
          "show_in_admin_status_list" => true,
          "label_count"               => _n_noop("Awaiting Receipt Approval (%s)", "Awaiting Receipts Approval (%s)", $this->td)
        )
      );
      register_post_status(
        "wc-receipt-rejected",
        array(
          "label"                     => _x("Receipt Rejected", "pst", $this->td),
          "public"                    => true,
          "exclude_from_search"       => false,
          "show_in_admin_all_list"    => true,
          "show_in_admin_status_list" => true,
          "label_count"               => _n_noop("Receipt Rejected (%s)", "Receipt Rejected (%s)", $this->td)
        )
      );
    }
    public function add_wc_order_statuses($order_statuses) {
      $new_order_statuses = array();
      foreach ($order_statuses as $key => $status) {
        $new_order_statuses[$key] = $status;
        if ("wc-pending" === $key) {
          $new_order_statuses["wc-receipt-upload"]   = _x("Awaiting Receipt Upload", "pst", $this->td);
          $new_order_statuses["wc-receipt-approval"] = _x("Awaiting Receipt Approval", "pst", $this->td);
          $new_order_statuses["wc-receipt-rejected"] = _x("Receipt Rejected", "pst", $this->td);
        }
      }
      return $new_order_statuses;
    }
    public function get_setting_options() {
      return array(
        array(
          "name" => "{$this->db_slug}_general",
          "data" => array(
            "{$this->db_slug}-clearunistall"   => "no",
            "{$this->db_slug}-cleardbunistall" => "no",
          )
        ),
      );
    }
    public function update_footer_info() {
      $f = "pepro_temp_stylesheet." . current_time("timestamp");
      wp_register_style($f, null);
      wp_add_inline_style($f, " #footer-left b a::before { content: ''; background: url('{$this->assets_url}backend/images/peprodev.svg') no-repeat; background-position-x: center; background-position-y: center; background-size: contain; width: 60px; height: 40px; display: inline-block; pointer-events: none; position: absolute; -webkit-margin-before: calc(-60px + 1rem); margin-block-start: calc(-60px + 1rem); -webkit-filter: opacity(0.0);
      filter: opacity(0.0); transition: all 0.3s ease-in-out; }#footer-left b a:hover::before { -webkit-filter: opacity(1.0); filter: opacity(1.0); transition: all 0.3s ease-in-out; }[dir=rtl] #footer-left b a::before {margin-inline-start: calc(30px);}");
      wp_enqueue_style($f);
      add_filter('admin_footer_text', function () {
        return sprintf(_x("Thanks for using %s products", "footer-copyright", $this->td), "<b><a href='https://pepro.dev/' target='_blank' >" . __("Pepro Dev", $this->td) . "</a></b>");
      }, 11000);
      add_filter('update_footer', function () {
        return sprintf(_x("%s — Version %s", "footer-copyright", $this->td), $this->title, $this->version);
      }, 1100);
    }
    public function get_request_order_key() {
      return isset($_GET["key"]) ? wc_clean(wp_unslash($_GET["key"])) : "";
    }
    public function can_access_order($order, $order_key = "") {
      if (!$order || !is_a($order, "WC_Order")) return false;
      if (current_user_can("manage_woocommerce") || current_user_can("edit_shop_orders")) return true;
      $customer_id = (int) $order->get_customer_id();
      if ($customer_id > 0) return is_user_logged_in() && get_current_user_id() === $customer_id;
      return !empty($order_key) && $order->key_is_valid($order_key);
    }
    public function get_show_on_statuses() {
      $statuses = get_option("peprobacsru_show_on_statuses", array("wc-pending", "wc-processing", "wc-on-hold", "wc-receipt-upload", "wc-receipt-approval", "wc-receipt-rejected"));
      return array_map(function ($i) { return str_replace("wc-", "", $i); }, (array) $statuses);
    }
    public function can_upload_receipt($order) {
      if (!$this->is_payment_method_allowed($order->get_payment_method())) return false;
      $status = $order->get_meta("receipt_upload_status", true);
      if (in_array($status, array("approved", "pending"), true)) return false;
      return $order->has_status($this->get_show_on_statuses());
    }
    public function handel_ajax_req() {
      if (wp_doing_ajax()) {
        $order_id  = isset($_POST["order"]) ? absint($_POST["order"]) : 0;
        $order_key = isset($_POST["order_key"]) ? wc_clean(wp_unslash($_POST["order_key"])) : "";
        $nonce     = isset($_POST["nonce"]) ? sanitize_text_field(wp_unslash($_POST["nonce"])) : "";
        if (!$order_id || !wp_verify_nonce($nonce, "{$this->db_slug}_upload_{$order_id}")) {
          wp_send_json_error(array("msg" => __("Unauthorized Access!", $this->td)), 403);
        }
        $order = wc_get_order($order_id);
        if (!$order || !$this->can_access_order($order, $order_key)) {
          wp_send_json_error(array("msg" => __("Unauthorized Access!", $this->td)), 403);
        }
        if (!$this->can_upload_receipt($order)) {
          wp_send_json_error(array("msg" => __("Uploading receipt is not allowed for this order.", $this->td)), 403);
        }

        // These files need to be included as dependencies when on the front end.
        require_once(ABSPATH . 'wp-admin/includes/image.php');
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/media.php');

        // Check if there's a valid non-zero-sized file
        if (isset($_FILES['file']['size']) && $_FILES['file']['size'] > 0) {
          $tmp_name  = isset($_FILES['file']['tmp_name']) ? $_FILES['file']['tmp_name'] : "";
          $file_name = isset($_FILES['file']['name']) ? sanitize_file_name(wp_unslash($_FILES['file']['name'])) : "";
          $mimes     = $this->get_allowed_upload_mimes();
          $filetype  = wp_check_filetype_and_ext($tmp_name, $file_name, $mimes);
          $real_mime = !empty($filetype['type']) ? $filetype['type'] : "";
          if ($real_mime && is_uploaded_file($tmp_name) && $this->_allowed_file_types($real_mime) && $_FILES['file']['size'] <= $this->_allowed_file_size() * 1024 * 1024) {
            $postOrder = $order->get_id();
            $_FILES['file']['name'] = sprintf("receipt-%d-%s.%s", $postOrder, wp_generate_password(24, false, false), !empty($filetype['ext']) ? $filetype['ext'] : "jpg");
            $post_data = array(
              "post_status" => "private",
              // translators: %s: order number
              "post_title"  => sprintf(__("Receipt for order #%s", $this->td), $order->get_order_number()),
            );
            add_filter("upload_dir", array($this, "change_receipt_upload_dir"));
            $attachment_id = media_handle_upload('file', OrderUtil::custom_orders_table_usage_is_enabled() ? 0 : $postOrder, $post_data, array("test_form" => false, "mimes" => $mimes));
            remove_filter("upload_dir", array($this, "change_receipt_upload_dir"));
            $datetime = current_time("Y-m-d H:i:s");
            if (!is_wp_error($attachment_id) && is_numeric($attachment_id)) {
              $order->update_meta_data("receipt_uploaded_attachment_id", $attachment_id);
              $order->update_meta_data("receipt_upload_date_uploaded", $datetime);
              $order->update_meta_data("receipt_upload_status", "pending");
              $status = "pending";
              $status_text = $this->get_status($status);
              if ("none" != $this->status_receipt_awaiting_approval) {
                $order->set_status($this->status_receipt_awaiting_approval, "<strong>Order Status Changed by PeproDev Upload Receipt</strong><br>");
              }
              update_post_meta($attachment_id, "_attached_order", $postOrder);
              $order->add_order_note("<strong>{$this->title}</strong><br>" . sprintf(__("Customer uploaded payment receipt image. %s", $this->td), "<br><a target='_blank' href='" . esc_url($this->get_receipt_url($attachment_id, $postOrder, "full")) . "'><img src='" . esc_url($this->get_receipt_url($attachment_id, $postOrder, "thumbnail")) . "' style='height: 50px; min-width: 50px; border-radius: 4px; border: 1px solid #eee;' /></a>"));
              $order->save();
              do_action("woocommerce_receipt_uploaded_notification", $postOrder);
              do_action("peprodev_uploadreceipt_customer_uploaded_receipt", $postOrder, $attachment_id);
              wp_send_json_success(
                array(
                  "msg"      => __("Upload completed successfully.", $this->td),
                  "date"     => date_i18n("Y-m-d l H:i:s", $datetime),
                  "status"   => $status,
                  "statustx" => $status_text,
                  "url"      => $this->generate_secure_preview_src($attachment_id, $order, false),
                )
              );
            } else {
              // The image was NOT uploaded successfully!
              wp_send_json_error(array("msg" => $attachment_id->get_error_message(),));
            }
          } else {
            // Validation Error
            wp_send_json_error(array(
              "msg" => __("There was an error uploading your file. Please check file type and size.", $this->td),
              // "mime_type"          => mime_content_type($_FILES['file']["tmp_name"]),
              // "filtered_file_type" => $this->_allowed_file_types(mime_content_type($_FILES['file']["tmp_name"])),
            ));
          }
        } else {
          // Check if there's a valid non-zero-sized file FAILED!
          wp_send_json_error(array(
            "msg" => __("There was an error uploading your file.", $this->td),
          ));
        }
        die();
      }
    }
    public function change_receipt_upload_dir($param) {
      $param['subdir'] = "/" . $this->folder_name;
      $param['url']    = $param['baseurl'] . "/" . $this->folder_name;
      $param['path']   = $param['basedir'] . "/" . $this->folder_name;
      $this->protect_receipt_dir($param['path']);
      return $param;
    }
    public function protect_receipt_dir($path = "") {
      if (empty($path)) {
        $uploads = wp_get_upload_dir();
        $path    = $uploads['basedir'] . "/" . $this->folder_name;
      }
      if (!wp_mkdir_p($path)) return false;
      require_once ABSPATH . "wp-admin/includes/class-wp-filesystem-base.php";
      require_once ABSPATH . "wp-admin/includes/class-wp-filesystem-direct.php";
      $filesystem = new WP_Filesystem_Direct(null);
      $htaccess   = trailingslashit($path) . ".htaccess";
      $marker     = "peprodev-receipt-protect-v2";
      if (!$filesystem->exists($htaccess) || false === strpos((string) $filesystem->get_contents($htaccess), $marker)) {
        $filesystem->put_contents($htaccess, "# PeproDev Receipt Uploader ({$marker})\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n", 0644);
      }
      if (!$filesystem->exists(trailingslashit($path) . "index.php")) {
        $filesystem->put_contents(trailingslashit($path) . "index.php", "<?php\n// Silence is golden.\n", 0644);
      }
      return true;
    }
    public function admin_init($hook) {
      if (get_option("peprobacsru_version") !== $this->version) {
        $this->protect_receipt_dir();
        update_option("peprobacsru_version", $this->version);
      }
      if (!$this->_wc_activated()) {
        add_action(
          'admin_notices',
          function () {
            echo "<div class=\"notice error\"><p>" . sprintf(
              _x('%1$s needs %2$s in order to function', "required-plugin", "$this->td"),
              "<strong>" . $this->title . "</strong>",
              "<a href='" . admin_url("plugin-install.php?s=woocommerce&tab=search&type=term") . "' style='text-decoration: none;' target='_blank'><strong>" .
                _x("WooCommerce", "required-plugin", "$this->td") . "</strong> </a>"
            ) . "</p></div>";
          }
        );
        include_once ABSPATH . 'wp-admin/includes/plugin.php';
        deactivate_plugins(plugin_basename(__FILE__));
      }
      $Pepro_Upload_Receipt_class_options = $this->get_setting_options();
      foreach ($Pepro_Upload_Receipt_class_options as $sections) {
        foreach ($sections["data"] as $id => $def) {
          add_option($id, $def);
          register_setting($sections["name"], $id);
        }
      }
    }
    public function _wc_activated() {
      if (!function_exists('is_woocommerce') || !class_exists('woocommerce')) {
        return false;
      }
      return true;
    }
    public function read_opt($mc, $def = "") {
      return get_option($mc) <> "" ? get_option($mc) : $def;
    }
  }
  /**
   * load plugin and load textdomain then set a global variable to access plugin class!
   *
   * @version 1.0.0
   * @since   1.0.0
   * @license https://pepro.dev/license Pepro.dev License
   */
  add_action("plugins_loaded", function () {
    global $Pepro_Upload_Receipt;
    $Pepro_Upload_Receipt = new peproDev_UploadReceiptWC;
  });
}
