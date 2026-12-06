<div class="modal fade" id="editClientModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">

            <form action="{{ route('secretary.area.clients.update', $client->id) }}" method="POST">
                @csrf
                @method('PUT')

                <div class="modal-header">
                    <h5 class="modal-title">Edit Client Information</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>

                <div class="modal-body" style="max-height: 70vh; overflow-y: auto;">

                    <div class="row">
                        <!-- Client Personal Info -->
                        <div class="col-md-6 border-right">
                            <h6 class="text-primary font-weight-bold mb-3">Personal Information</h6>
                            <div class="form-group">
                                <label>Full Name</label>
                                <input type="text" name="fullname" class="form-control"
                                    value="{{ $client->fullname }}" required>
                            </div>

                            <div class="form-group">
                                <label>Phone</label>
                                <input type="text" name="phone" class="form-control" value="{{ $client->phone }}"
                                    required>
                            </div>

                            <div class="form-group">
                                <label>Phone 2</label>
                                <input type="text" name="phone_number_2" class="form-control"
                                    value="{{ $client->phone_number_2 }}">
                            </div>

                            <div class="form-group">
                                <label>Gender</label>
                                <select name="gender" class="form-control" required>
                                    <option value="male"
                                        {{ strtolower($client->gender) == 'male' ? 'selected' : '' }}>
                                        Male
                                    </option>
                                    <option value="female"
                                        {{ strtolower($client->gender) == 'female' ? 'selected' : '' }}>
                                        Female</option>
                                </select>
                            </div>

                            @if (isset($allAreas) && count($allAreas) > 0)
                                <div class="form-group">
                                    <label>Assigned Area / Location</label>
                                    <select name="area_id" id="sec_edit_info_area_id" class="form-control" data-initial-area-name="{{ $areas_name ?? '' }}" required>
                                        @foreach ($allAreas as $areaOption)
                                            <option value="{{ $areaOption->id }}"
                                                data-area-name="{{ $areaOption->areas_name }}"
                                                {{ ($client->area_id == $areaOption->id || ($location_name == $areaOption->location_name && $areas_name == $areaOption->areas_name)) ? 'selected' : '' }}>
                                                {{ $areaOption->location_name }} - [{{ $areaOption->areas_name }}]
                                            </option>
                                        @endforeach
                                    </select>
                                    <small class="text-muted">
                                        <i class="fas fa-info-circle"></i> Changing area preserves all loan & payment history.
                                    </small>
                                </div>
                            @endif

                            <div class="form-group mt-2 mb-0 p-2 rounded" style="background-color: #f0fdf4; border: 1px solid #bbf7d0;">
                                <div class="custom-control custom-checkbox">
                                    <input type="checkbox" class="custom-control-input" id="sec_edit_info_from_sa" name="from_sa" value="1"
                                        {{ !empty($client->from_sa) ? 'checked' : '' }}>
                                    <label class="custom-control-label font-weight-bold text-success" for="sec_edit_info_from_sa" style="cursor: pointer;">
                                        FROM SA
                                    </label>
                                </div>
                                <small class="text-muted d-block mt-1">
                                    <i class="fas fa-info-circle"></i> Check if this client came from an SA area (e.g. FC-SA1). Checked clients appear in <strong class="text-success">green</strong> on the Weekly Collection Report.
                                </small>
                            </div>
                        </div>

                        <!-- Latest Loan Info -->
                        <div class="col-md-6">
                            @if ($latestLoan)
                                <h6 class="text-primary font-weight-bold mb-3">Latest Loan Information</h6>
                                <input type="hidden" name="loan_id" value="{{ $latestLoan->id }}">

                                <div class="form-group">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <label class="mb-0 font-weight-bold">PN Number *</label>
                                        <span class="badge badge-warning text-dark font-weight-bold px-2 py-1" style="font-size: 12px; background-color: #fff3cd; border: 1px solid #ffeeba;">
                                            LAST PN: <span class="text-danger">[{{ getAreaLastPn($client->area_id) }}]</span>
                                        </span>
                                    </div>
                                    <input type="text" name="pn_number" class="form-control font-weight-bold"
                                        value="{{ $latestLoan->pn_number }}" required>
                                </div>

                                <div class="form-group">
                                    <label>Release Number *</label>
                                    <input type="text" name="release_number" class="form-control"
                                        value="{{ $latestLoan->release_number }}" required>
                                </div>

                                <div class="form-row">
                                    <div class="form-group col-md-6">
                                        <label>Loan From *</label>
                                        <input type="date" name="loan_from" id="sec_edit_info_loan_from"
                                            class="form-control" value="{{ $latestLoan->loan_from }}" required>
                                    </div>
                                    <div class="form-group col-md-6">
                                        <label>Loan To *</label>
                                        <input type="date" name="loan_to" id="sec_edit_info_loan_to"
                                            class="form-control" value="{{ $latestLoan->loan_to }}" required>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <div class="form-group col-md-6">
                                        <label>Loan Amount *</label>
                                        <input type="number" step="any" min="0" name="loan_amount" id="sec_edit_info_loan_amount"
                                            class="form-control" value="{{ $latestLoan->loan_amount }}" required>
                                    </div>

                                    <div class="form-group col-md-6">
                                        <label>Balance *</label>
                                        <input type="number" step="any" min="0" name="balance" id="sec_edit_info_balance"
                                            class="form-control" value="{{ $latestLoan->balance }}" required>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label>Daily Payment *</label>
                                    <input type="number" step="any" min="0" name="daily" id="sec_edit_info_daily" class="form-control"
                                        value="{{ $latestLoan->daily }}" required>
                                </div>

                                <div class="form-group">
                                    <label>Loan Terms</label>
                                    <input type="text" name="loan_terms" class="form-control bg-gray text-white"
                                        value="100" readonly>
                                </div>
                            @else
                                <div class="alert alert-info">
                                    No loan history found for this client.
                                </div>
                            @endif
                        </div>
                    </div>

                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">
                        Cancel
                    </button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Save changes
                    </button>
                </div>

            </form>

        </div>
    </div>
</div>

<script>
    // Date calculation for Edit Information Modal (Secretary)
    const secEditInfoLoanFrom = document.getElementById('sec_edit_info_loan_from');
    if (secEditInfoLoanFrom) {
        secEditInfoLoanFrom.addEventListener('change', function() {
            const fromDate = this.value;
            if (fromDate) {
                const date = new Date(fromDate);
                date.setDate(date.getDate() + 99);
                const toDate = date.toISOString().split('T')[0];
                document.getElementById('sec_edit_info_loan_to').value = toDate;
            }
        });
    }

    // Auto-check FROM SA when moving a client out of any SA area into a regular area
    const secEditInfoAreaSelect = document.getElementById('sec_edit_info_area_id');
    const secEditInfoFromSaCheckbox = document.getElementById('sec_edit_info_from_sa');
    if (secEditInfoAreaSelect && secEditInfoFromSaCheckbox) {
        const isSaArea = (name) => /(?:^|[^a-zA-Z])SA(?:\d|[^a-zA-Z]|$)/i.test((name || '').trim());
        const initialAreaName = secEditInfoAreaSelect.getAttribute('data-initial-area-name') || '';

        secEditInfoAreaSelect.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            const targetAreaName = selectedOption ? (selectedOption.getAttribute('data-area-name') || '') : '';
            if (isSaArea(initialAreaName) && !isSaArea(targetAreaName)) {
                secEditInfoFromSaCheckbox.checked = true;
            }
        });
    }
</script>
