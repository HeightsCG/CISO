<div class="panel record__panel" id="client_training_panel" data-client-id="<?php echo (int) $this->client['id']; ?>">
    <div class="panel__head">
        <h2 class="panel__title">Training</h2>
        <div class="tclient__head">
            <?php if (TrainingAccess::can('client.toggle')) { ?>
            <div class="form-check form-switch tclient__switch">
                <input class="form-check-input" type="checkbox" role="switch" id="client_training_switch" disabled>
                <label class="form-check-label" for="client_training_switch" id="client_training_switch_label">Training Off</label>
            </div>
            <?php } else { ?>
            <span class="status status--info" id="client_training_state" hidden></span>
            <?php } ?>
        </div>
    </div>
    <div class="panel__body panel__body--flush tclient__body">
        <table class="data listpage__table" id="client_training_table" hidden>
            <thead>
                <tr>
                    <th scope="col">Program</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="num tclient__hide-sm">Months</th>
                    <th scope="col" class="num">Learners</th>
                </tr>
            </thead>
            <tbody id="client_training_list"></tbody>
        </table>
        <p class="tiles__empty" id="client_training_empty"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading training&hellip;</p>
    </div>
</div>

<script>
$(document).ready(function () {

    var panel = $('#client_training_panel');
    var client_id = Number(panel.data('client-id'));
    var TONE = {
        'Draft': 'status--info',
        'Scheduled': '',
        'Active': 'status--ok',
        'Paused': 'status--moderate',
        'Completed': 'status--ok',
        'Archived': 'status--info'
    };

    function show_state(on) {
        $('#client_training_switch').prop('checked', on);
        $('#client_training_switch_label').text(on ? 'Training On' : 'Training Off');
        $('#client_training_state').text(on ? 'Training On' : 'Training Off').toggleClass('status--ok', on).toggleClass('status--info', !on).prop('hidden', false);
    }

    function load_training() {
        ApiDataSvc.apiCall('post', 'training_client_programs', {
            client_id: client_id
        }, function (data) {
            var obj = JSON.parse(data);
            if (!obj.success) {
                $('#client_training_empty').text(obj.message);
                return;
            }
            var html = '';
            obj.programs.forEach(function (p) {
                html += '<tr class="rowlink">'
                    + '<td><a class="rowlink__a listpage__name" href="/training/program/id/' + Number(p.id) + '">' + esc(p.title) + '</a></td>'
                    + '<td><span class="status ' + (TONE[p.program_status] || '') + '">' + esc(p.program_status) + '</span></td>'
                    + '<td class="num tclient__hide-sm">' + Number(p.length_months) + '</td>'
                    + '<td class="num">' + Number(p.enrolled_count) + '</td>'
                    + '</tr>';
            });
            $('#client_training_list').html(html);
            $('#client_training_table').prop('hidden', obj.programs.length === 0);
            $('#client_training_empty').prop('hidden', obj.programs.length > 0).text(obj.training_enabled ? 'No training programs for this client yet.' : 'Training is turned off for this client.');
            show_state(obj.training_enabled);
            $('#client_training_switch').prop('disabled', false);
        });
    }

    $("#client_training_switch").change(function () {
        var on = $(this).is(':checked');
        set_loading('#client_training_switch', true);
        ApiDataSvc.apiCall('post', 'training_client_toggle', {
            client_id: client_id,
            enabled: on ? '1' : '0'
        }, function (data) {
            var obj = JSON.parse(data);
            set_loading('#client_training_switch', false);
            if (!obj.success) {
                show_state(!on);
                toastr.error(obj.message);
                return;
            }
            toastr.success(obj.message);
            load_training();
        });
    });

    load_training();
});
</script>
