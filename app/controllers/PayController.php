<?php
class PayController extends Controller {

    public $protected = 0;

    public $invoices_model;
    public $companies_model;

    public function __construct(){
        parent::__construct();
        $this->invoices_model = new InvoicesModel();
        $this->companies_model = new CompaniesModel();
    }

    /**
     * The page an invoice email links to. The token is the only key: invoice
     * contacts usually have no account, and the token is 256 random bits.
     */
    public function invoiceAction(){

        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');

        $invoice = $this->invoices_model->by_pay_token(Main::get_param('token'));

        if ($invoice === null) {
            Errors::page_not_found();
            return;
        }

        $company = $this->companies_model->get_company($invoice['company_id']);

        $this->view->invoice = $invoice;
        $this->view->items = $this->invoices_model->get_invoice_items($invoice['id']);
        $this->view->company = (is_array($company) && count($company) === 1) ? $company[0] : array();
        $this->view->publish_key = StripeService::publish_key();
        $this->view->pay_page();
    }

    /** The invoice PDF for the same token, shown in the browser rather than downloaded. */
    public function pdfAction(){

        $invoice = $this->invoices_model->by_pay_token(Main::get_param('token'));

        if ($invoice === null) {
            Errors::page_not_found();
            return;
        }

        $company  = $this->companies_model->get_company($invoice['company_id']);
        $pdf      = InvoicePdf::render($invoice, $this->invoices_model->get_invoice_items($invoice['id']), (is_array($company) && count($company) === 1) ? $company[0] : array());
        $filename = preg_replace('/[^A-Za-z0-9\-]/', '', (string) $invoice['invoice_number']);

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="'.($filename === '' ? 'invoice' : $filename).'.pdf"');
        header('Content-Length: '.strlen($pdf));
        header('X-Content-Type-Options: nosniff');
        header('X-Robots-Tag: noindex, nofollow');

        echo $pdf;
    }

}
