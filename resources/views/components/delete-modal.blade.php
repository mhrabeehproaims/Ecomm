{{-- Delete modal component --}}
@props(['id', 'form_id'])

<div class="modal fade modal-md" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}Label" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="{{ $form_id }}">
                <div class="modal-header">
                    <h5 class="modal-title" id="{{ $id }}Label">Confirm Delete</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                {{-- hidden input (inside form now) --}}
                <input type="hidden" name="hidden_id" id="hidden_id">

                <div class="modal-body">
                    <div class="container-fluid text-center">
                        <div class="delete-modal-icon mb-3"><i class="bx bx-trash" aria-hidden="true"></i></div>
                        <h4 class="font-size-18">Delete <span class="name text-primary"></span>?</h4>
                        <p class="text-muted mb-0">This action cannot be undone.</p>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary delete-confirm">Delete</button>
                </div>
            </form>
        </div>
    </div>
</div>
