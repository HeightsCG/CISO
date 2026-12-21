<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<?php echo CSRF::meta(); ?>
<title><?php echo htmlspecialchars('Invoice '.$this->invoice['invoice_number'].' from '.html_entity_decode((string) ($this->company['company_name'] ?? Main::site_name()), ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/2.1.4/toastr.min.css">
<link rel="stylesheet" href="/css/site.css?v=<?php echo (int) @filemtime(Main::app_path().'/public/css/site.css'); ?>">
<script src="https://code.jquery.com/jquery-4.0.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/2.1.4/toastr.min.js"></script>
<script src="https://kit.fontawesome.com/5ec0dddd80.js" crossorigin="anonymous"></script>
<script src="/js/api.data.js?v=<?php echo (int) @filemtime(Main::app_path().'/public/js/api.data.js'); ?>"></script>
<script src="/js/site.js?v=<?php echo (int) @filemtime(Main::app_path().'/public/js/site.js'); ?>"></script>
<script src="https://js.stripe.com/v3/"></script>
</head>
<body class="paypage" style="--accent: <?php echo ReportRenderer::brand($this->company); ?>; --accent-hover: <?php echo ReportRenderer::brand($this->company); ?>; --brand: <?php echo ReportRenderer::brand($this->company); ?>;">

<div class="page paypage__page">
    <div class="paypage__brand">
        <?php if (preg_match('#^https://#', (string) ($this->company['logo_path'] ?? ''))) { ?>
        <img class="paypage__logo" src="<?php echo htmlspecialchars($this->company['logo_path'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($this->company['company_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
        <?php } else { ?>
        <span class="paypage__firm"><?php echo htmlspecialchars($this->company['company_name'] ?? Main::site_name(), ENT_QUOTES, 'UTF-8'); ?></span>
        <?php } ?>
        <div class="paypage__contact">
            <strong><?php echo htmlspecialchars($this->company['company_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?></strong>
            <?php echo (trim((string) ($this->company['address_1'] ?? '')) === '' ? '' : '<span>'.htmlspecialchars($this->company['address_1'], ENT_QUOTES, 'UTF-8').'</span>'); ?>
            <?php echo (trim((string) ($this->company['city'] ?? '')) === '' ? '' : '<span>'.htmlspecialchars(trim($this->company['city'].', '.$this->company['state'].' '.($this->company['postal_code'] ?? ''), ', '), ENT_QUOTES, 'UTF-8').'</span>'); ?>
            <?php echo (trim((string) ($this->company['website'] ?? '')) === '' ? '' : '<span>'.htmlspecialchars(preg_replace('#^https?://#', '', $this->company['website']), ENT_QUOTES, 'UTF-8').'</span>'); ?>
        </div>
    </div>

    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title"><?php echo htmlspecialchars($this->invoice['invoice_number'], ENT_QUOTES, 'UTF-8'); ?></h1>
            <p class="headline__sub">
                <span class="headline__status <?php echo ($this->invoice['invoice_status'] === 'Paid' ? 'is-ok' : ($this->invoice['invoice_status'] === 'Open' ? 'is-progress' : 'is-muted')); ?>" id="pay_state"><?php echo htmlspecialchars($this->invoice['invoice_status_display'], ENT_QUOTES, 'UTF-8'); ?></span>
            </p>
        </div>
        <div class="headline__actions">
            <a class="btn btn--secondary btn--pill" href="/pay/pdf/token/<?php echo htmlspecialchars($this->invoice['pay_token'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener"><i class="fa-regular fa-file-pdf"></i> View PDF</a>
            <?php if ($this->invoice['invoice_status'] === 'Open' && (int) $this->invoice['amount_due_cents'] > 0) { ?>
            <button type="button" class="btn btn--primary btn--pill" id="do_pay_open"><i class="fa-regular fa-credit-card"></i> Pay <?php echo htmlspecialchars($this->invoice['amount_due_display'], ENT_QUOTES, 'UTF-8'); ?></button>
            <?php } ?>
        </div>
    </header>

    <div class="invoice-main">

        <div class="invoice-doc invoice-doc--header">
            <div class="masthead">
                <div class="masthead__cell">
                    <span class="lbl">Bill to</span>
                    <div class="masthead__value"><?php echo htmlspecialchars($this->invoice['client_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="masthead__sub">
                        <?php echo ($this->invoice['client_address_1'] === '' ? '' : htmlspecialchars($this->invoice['client_address_1'], ENT_QUOTES, 'UTF-8').'<br>'); ?>
                        <?php echo ($this->invoice['client_address_2'] === '' ? '' : htmlspecialchars($this->invoice['client_address_2'], ENT_QUOTES, 'UTF-8').'<br>'); ?>
                        <?php echo htmlspecialchars(trim(implode(', ', array_filter(array($this->invoice['client_city'], trim($this->invoice['client_state'].' '.$this->invoice['client_postal_code']))))), ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                </div>
                <div class="masthead__cell">
                    <span class="lbl">Issued</span>
                    <div class="masthead__value"><?php echo htmlspecialchars((string) ($this->invoice['finalized_display'] ?? $this->invoice['date_created_display']), ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div class="masthead__cell">
                    <span class="lbl">Due</span>
                    <div class="masthead__value"><?php echo htmlspecialchars(($this->invoice['due_date'] !== null ? $this->invoice['due_date_display'] : 'On receipt'), ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div class="masthead__cell">
                    <span class="lbl">Amount due</span>
                    <div class="masthead__value"><?php echo htmlspecialchars(strtoupper($this->invoice['currency']).' '.Money::figure($this->invoice['invoice_status'] === 'Void' ? 0 : $this->invoice['amount_due_cents']), ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            </div>
        </div>

        <div class="invoice-doc">
            <div class="lines__head">
                <h2 class="lines__title">Line Items</h2>
            </div>
            <div class="table-wrap lines__scroll">
                <table class="data ledger ledger--static">
                    <thead>
                        <tr>
                            <th scope="col" class="idx"><span class="sr-only">Line</span></th>
                            <th scope="col">Description</th>
                            <th scope="col" class="num quantity">Quantity</th>
                            <th scope="col" class="num unit">Unit Amount</th>
                            <th scope="col" class="num amount">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($this->items as $index => $item) { ?>
                        <tr>
                            <td class="idx"><?php echo $index + 1; ?></td>
                            <td class="ledger__desc"><?php echo htmlspecialchars($item['item_description'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="num"><?php echo htmlspecialchars(Money::format_quantity($item['quantity_milli']), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="num"><?php echo htmlspecialchars(Money::figure($item['unit_amount_cents']), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="num ledger__amount"><?php echo htmlspecialchars(Money::figure($item['amount_cents']), ENT_QUOTES, 'UTF-8'); ?></td>
                        </tr>
                        <?php } ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="4" class="ledger__foot-label">Total</td>
                            <td class="num ledger__amount"><?php echo htmlspecialchars(Money::figure($this->invoice['total_cents']), ENT_QUOTES, 'UTF-8'); ?></td>
                        </tr>
                        <tr>
                            <td colspan="4" class="ledger__foot-label">Paid</td>
                            <td class="num ledger__amount"><?php echo htmlspecialchars(Money::figure($this->invoice['amount_paid_cents']), ENT_QUOTES, 'UTF-8'); ?></td>
                        </tr>
                        <tr class="ledger__foot-total">
                            <td colspan="4" class="ledger__foot-label">Balance <?php echo htmlspecialchars(strtoupper($this->invoice['currency']), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="num ledger__amount"><?php echo htmlspecialchars(Money::figure($this->invoice['invoice_status'] === 'Void' ? 0 : $this->invoice['amount_due_cents']), ENT_QUOTES, 'UTF-8'); ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <?php if ($this->invoice['invoice_footer'] !== '') { ?>
        <p class="paypage__footer"><?php echo htmlspecialchars($this->invoice['invoice_footer'], ENT_QUOTES, 'UTF-8'); ?></p>
        <?php } ?>

    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="pay_modal" tabindex="-1" aria-labelledby="pay_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="pay_modal_title">Pay <?php echo htmlspecialchars($this->invoice['amount_due_display'], ENT_QUOTES, 'UTF-8'); ?></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="pay_element" class="pay__element"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_pay" class="btn btn--primary">Pay Now</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var token = <?php echo json_encode((string) $this->invoice['pay_token']); ?>;
    var stripe = null;
    var elements = null;

    $('#do_pay_open').click(function () {

        set_loading('#do_pay_open', true);

        ApiDataSvc.apiCall('post', 'pay_invoice_start', { token: token }, function (data) {

            var obj = JSON.parse(data);

            set_loading('#do_pay_open', false);

            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }

            stripe = Stripe(<?php echo json_encode((string) $this->publish_key); ?>, { stripeAccount: obj.account });

            $('#pay_element').empty();

            elements = stripe.elements({
                clientSecret: obj.client_secret,
                appearance: {
                    theme: 'stripe',
                    variables: {
                        colorPrimary: <?php echo json_encode(ReportRenderer::brand($this->company)); ?>,
                        fontFamily: 'Inter, system-ui, sans-serif'
                    }
                },
                fonts: [
                    {
                        cssSrc: 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap'
                    }
                ]
            });

            elements.create('payment', {
                wallets: {
                    link: 'never'
                }
            }).mount('#pay_element');

            modal('pay_modal').show();
        });
    });

    function refresh(tries) {
        ApiDataSvc.apiCall('post', 'pay_invoice_refresh', { token: token }, function (data) {

            var obj = JSON.parse(data);

            if (obj.success && obj.invoice_status !== 'Open') {
                window.location.reload();
                return;
            }

            if (tries > 1) {
                setTimeout(function () {
                    refresh(tries - 1);
                }, 2000);
            }
        });
    }

    $('#do_pay').click(function () {

        set_loading('#do_pay', true);

        stripe.confirmPayment({
            elements: elements,
            redirect: 'if_required'
        }).then(function (result) {

            set_loading('#do_pay', false);

            if (result.error && result.error.code !== 'payment_intent_unexpected_state') {
                toastr.error(result.error.message);
                return;
            }

            modal('pay_modal').hide();
            $('#do_pay_open').remove();
            toastr.success('Thank you. Your payment has been received.');
            refresh(5);
        });
    });

});
</script>
</body>
</html>
