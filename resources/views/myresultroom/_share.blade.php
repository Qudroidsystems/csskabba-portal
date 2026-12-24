{{-- "Share score entry": lets a subject teacher ask for a colleague to enter their scores.
     An admin approves it, unless the teacher may approve too.
     Uses window.ResultRoom, set up in myresultroom/index.blade.php. --}}
<div class="modal fade" id="shareModal" tabindex="-1" aria-labelledby="shareModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="shareModalTitle"><i class="ri-user-shared-line me-1"></i>Share score entry</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-3">
                    Let another member of staff enter scores for your subject, for example a part-time or temporary teacher.
                    The subject stays yours, and the permission covers this term only.
                    @cannot('Approve score-delegations') An admin must approve it before they can start. @endcannot
                </p>

                <div id="shareCurrentWrap" class="mb-3">
                    <label class="filter-label">People for <span id="shareSubjectName"></span></label>
                    <ul class="list-group" id="shareCurrent"></ul>
                </div>

                <form id="shareForm" autocomplete="off">
                    <label class="filter-label" for="shareStaffSearch">Staff member</label>
                    <input type="search" id="shareStaffSearch" class="filter-select" placeholder="Type a name…">
                    <div class="list-group mt-1 mb-3" id="shareStaffList" style="max-height:190px;overflow-y:auto;"></div>

                    <label class="filter-label">Subjects</label>
                    <div id="shareSubjects" class="border rounded p-2 mb-3" style="max-height:170px;overflow-y:auto;"></div>

                    <label class="filter-label" for="shareExpires">Last day (optional)</label>
                    <input type="date" id="shareExpires" class="filter-select" min="{{ now()->toDateString() }}">
                    <div class="form-text">Leave empty to allow it until you remove it.</div>

                    <div class="alert alert-danger d-none mt-3 mb-0" id="shareError"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                <button type="submit" form="shareForm" class="btn btn-primary" id="shareSubmit">{{ $submit = auth()->user()->can('Approve score-delegations') ? 'Give permission' : 'Send for approval' }}</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {
    const room  = window.ResultRoom;
    const esc   = room.escHtml;
    const url   = '{{ route("myresultroom.share.store") }}';
    const csrf  = '{{ csrf_token() }}';
    let sheetId = null;      // the subject whose Share button was pressed
    let staff   = null;      // chosen staff member { id, name }
    let timer   = null;
    let search  = 0;

    const mine    = () => room.subjects().filter(s => !s.shared_by);
    const current = () => mine().find(s => Number(s.subjectclassid) === sheetId);

    function showError(message) {
        $('#shareError').toggleClass('d-none', !message).text(message || '');
    }

    function errorFrom(xhr) {
        const data = xhr.responseJSON || {};
        return data.errors ? Object.values(data.errors).flat().join(' ') : (data.message || 'Something went wrong. Please try again.');
    }

    function renderCurrent() {
        const subject = current();
        const people  = (subject && subject.shared_with) || [];
        $('#shareSubjectName').text(subject ? `${subject.subject}, ${subject.schoolclass}` : '');
        $('#shareCurrentWrap').toggleClass('d-none', people.length === 0);
        $('#shareCurrent').html(people.map(p => `
            <li class="list-group-item d-flex justify-content-between align-items-center py-2">
                <span>${esc(p.name)}${p.expires_on ? `<small class="text-muted d-block">Until ${esc(p.expires_on)}</small>` : ''}${p.pending ? '<small class="text-warning-emphasis d-block">Waiting for admin approval</small>' : ''}</span>
                <button type="button" class="btn btn-sm btn-outline-danger share-remove" data-id="${p.id}">Remove</button>
            </li>`).join(''));
    }

    function renderSubjects() {
        $('#shareSubjects').html(mine().map(s => `
            <div class="form-check">
                <input class="form-check-input" type="checkbox" value="${s.subjectclassid}" id="share-sjc-${s.subjectclassid}"
                       ${Number(s.subjectclassid) === sheetId ? 'checked' : ''}>
                <label class="form-check-label" for="share-sjc-${s.subjectclassid}">${esc(s.subject)}, ${esc(s.schoolclass)}</label>
            </div>`).join(''));
    }

    function loadStaff() {
        const turn = ++search;
        $.getJSON('{{ route("myresultroom.share.staff") }}', { q: $('#shareStaffSearch').val() })
            .done(res => {
                if (turn !== search) return; // a newer search is on its way
                $('#shareStaffList').html(res.staff.length
                    ? res.staff.map(u => `<button type="button" class="list-group-item list-group-item-action py-2 share-staff" data-id="${u.id}">${esc(u.name)}</button>`).join('')
                    : '<div class="list-group-item text-muted py-2">No staff member with that name.</div>');
            })
            .fail(xhr => showError(errorFrom(xhr)));
    }

    // Put the fresh list of people back on the cards.
    function applyShares(shares) {
        shares.forEach(row => {
            const subject = mine().find(s => Number(s.subjectclassid) === row.subjectclassid);
            if (subject) subject.shared_with = row.shared_with;
        });
        room.refresh();
        renderCurrent();
    }

    $(document).on('click', '.btn-share', function () {
        sheetId = Number(this.dataset.id);
        staff   = null;
        showError('');
        $('#shareStaffSearch, #shareExpires').val('');
        $('#shareStaffList').empty();
        renderCurrent();
        renderSubjects();
        loadStaff();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('shareModal')).show();
    });

    $('#shareStaffSearch').on('input', function () {
        staff = null;
        clearTimeout(timer);
        timer = setTimeout(loadStaff, 250);
    });

    $('#shareStaffList').on('click', '.share-staff', function () {
        staff = { id: Number(this.dataset.id), name: this.textContent };
        ++search;
        clearTimeout(timer);
        $('#shareStaffSearch').val(staff.name);
        $('.share-staff').removeClass('active');
        $(this).addClass('active');
        showError('');
    });

    $('#shareForm').on('submit', function (e) {
        e.preventDefault();
        const ids = $('#shareSubjects input:checked').map((i, el) => Number(el.value)).get();
        if (!staff)      return showError('Please choose a staff member from the list.');
        if (!ids.length) return showError('Please tick at least one subject.');

        showError('');
        const $btn = $('#shareSubmit').prop('disabled', true).text('Saving…');
        $.ajax({
            url, type: 'POST', dataType: 'json', headers: { 'X-CSRF-TOKEN': csrf },
            data: { delegate_id: staff.id, subjectclass_ids: ids, expires_on: $('#shareExpires').val() },
        }).done(res => {
            applyShares(res.shares);
            staff = null;
            $('#shareStaffSearch').val('');
            $('.share-staff').removeClass('active');
            room.toast('success', 'Saved', esc(res.message));
        }).fail(xhr => showError(errorFrom(xhr)))
          .always(() => $btn.prop('disabled', false).text('{{ $submit }}'));
    });

    $('#shareCurrent').on('click', '.share-remove', function () {
        const $btn = $(this).prop('disabled', true);
        $.ajax({ url: `${url}/${this.dataset.id}`, type: 'DELETE', dataType: 'json', headers: { 'X-CSRF-TOKEN': csrf } })
            .done(res => { applyShares(res.shares); room.toast('success', 'Permission removed', ''); })
            .fail(xhr => { $btn.prop('disabled', false); showError(errorFrom(xhr)); });
    });
});
</script>
