<div class="page page--list">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title">Email Log</h1>
        </div>
    </header>

    <div class="panel listpage">
        <div class="panel__head roster__toolbar">
            <input type="search" id="tse_search" class="input roster__search" placeholder="Search by learner or subject" autocomplete="off" spellcheck="false" aria-label="Search Emails">
            <div class="roster__filters">
                <span class="badge <?php echo $this->email_live ? 'badge--active' : 'badge--inactive'; ?> tsched-mode" title="<?php echo $this->email_live ? 'Monthly Email Is Live' : 'Logged Only, Nothing Is Delivered'; ?>"><?php echo $this->email_live ? 'Live' : 'Logged Only'; ?></span>
                <div class="roster__filter">
                    <label for="tse_client" class="visually-hidden">Client</label>
                    <select id="tse_client" class="form-control" data-style="form-control" data-live-search="true">
                        <option value="">All Clients</option>
                        <?php foreach ($this->clients as $client) { ?>
                        <option value="<?php echo (int) $client['id']; ?>"><?php echo htmlspecialchars($client['name'], ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php } ?>
                    </select>
                </div>
                <div class="roster__filter">
                    <label for="tse_month" class="visually-hidden">Month</label>
                    <select id="tse_month" class="form-control" data-style="form-control">
                        <option value="">All Months</option>
                        <?php foreach ($this->months as $month) { ?>
                        <option value="<?php echo htmlspecialchars($month['value'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($month['label'], ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php } ?>
                    </select>
                </div>
            </div>
        </div>
        <div class="panel__body panel__body--flush listpage__body">
            <table class="data listpage__table" id="tse_table" hidden>
                <thead>
                    <tr>
                        <th scope="col">Learner</th>
                        <th scope="col">Client</th>
                        <th scope="col">Month</th>
                        <th scope="col">Subject</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody id="tse_list"></tbody>
            </table>
            <p class="tiles__empty" id="tse_empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading emails&hellip;</p>
        </div>
    </div>
</div>

<div class="modal fade" id="tse_modal" tabindex="-1" aria-labelledby="tse_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="tse_modal_title">Email</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <dl class="tsched-meta">
                    <div><dt>To</dt><dd id="tse_to"></dd></div>
                    <div><dt>Month</dt><dd id="tse_month_label"></dd></div>
                    <div><dt>Status</dt><dd id="tse_status"></dd></div>
                    <div><dt>Items</dt><dd id="tse_items"></dd></div>
                </dl>
                <p class="panel__note" id="tse_note" hidden></p>
                <iframe class="tsched-frame" id="tse_frame" title="Email As Sent" sandbox="" referrerpolicy="no-referrer"></iframe>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var emails = [];
    var TONE = {
        'Logged': 'status--info',
        'Sent': 'status--ok',
        'Failed': 'status--critical'
    };

    function render() {
        var term = $('#tse_search').val().trim().toLowerCase();
        var html = '';
        var shown = 0;

        emails.forEach(function (e) {
            if (term !== '' && (e.learner + ' ' + e.to_email + ' ' + e.subject).toLowerCase().indexOf(term) === -1) {
                return;
            }
            shown++;
            html += '<tr class="rowlink">'
                + '<td><button type="button" class="rowlink__a tsched-open listpage__name" data-id="' + Number(e.id) + '">' + esc(e.learner) + '</button>'
                + '<span class="listpage__sub">' + esc(e.to_email) + '</span></td>'
                + '<td>' + esc(e.client_name) + '</td>'
                + '<td>' + esc(e.month) + '</td>'
                + '<td>' + esc(e.subject) + '</td>'
                + '<td><span class="status ' + (TONE[e.delivery_status] || '') + '">' + esc(e.delivery_status) + '</span></td>'
                + '</tr>';
        });

        $('#tse_list').html(html);
        $('#tse_table').prop('hidden', shown === 0);
        $('#tse_empty').prop('hidden', shown > 0).text(emails.length === 0 ? 'No emails yet.' : 'No emails match your search.');
    }

    function load() {
        $('#tse_table').prop('hidden', true);
        $('#tse_empty').prop('hidden', false).text('Loading emails\u2026');

        ApiDataSvc.apiCall('post', 'training_schedule_emails', {
            client_id: $('#tse_client').val() || '',
            month: $('#tse_month').val() || ''
        }, function (data) {
            var obj = JSON.parse(data);
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            emails = obj.emails;
            render();
        });
    }

    $("#tse_search").on("input", render);
    $("#tse_client, #tse_month").change(load);

    $("#tse_list").on("click", ".tsched-open", function () {
        var button = $(this);

        set_loading(button, true);

        ApiDataSvc.apiCall('post', 'training_schedule_email', {
            email_id: button.data('id')
        }, function (data) {
            set_loading(button, false);
            var obj = JSON.parse(data);
            if (!obj.success) {
                toastr.error(obj.message);
                return;
            }
            var e = obj.email;
            $('#tse_modal_title').text(e.subject);
            $('#tse_to').text(e.learner + ' <' + e.to_email + '>');
            $('#tse_month_label').text(e.month);
            $('#tse_status').html('<span class="status ' + (TONE[e.delivery_status] || '') + '">' + esc(e.delivery_status) + '</span>');
            $('#tse_items').text(e.item_count);
            $('#tse_note').text(e.delivery_note).prop('hidden', e.delivery_note === '');
            $('#tse_frame').attr('srcdoc', e.body);
            modal('tse_modal').show();
        });
    });

    load();
});
</script>
