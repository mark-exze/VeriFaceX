<dialog id="destructiveActionDialog" class="destructive-action-dialog" data-preview-url="{{ route('safeguards.preview') }}" aria-labelledby="destructiveActionTitle" aria-describedby="destructiveActionSummary">
    <form method="dialog" id="destructiveConfirmationForm">
        <div class="modal-header"><div><span class="modal-kicker">Review action</span><h2 id="destructiveActionTitle">Confirm action</h2></div></div>
        <div class="modal-body">
            <strong id="destructiveActionRecord"></strong>
            <p id="destructiveActionSummary"></p>
            <p id="destructiveActionCount"></p>
            <ul id="destructiveActionRelated"></ul>
            <label id="destructivePasswordLabel">Your current account password<input type="password" id="destructivePassword" autocomplete="current-password" class="form-input" maxlength="1024"></label>
            <label id="destructivePhraseLabel"><span id="destructivePhrasePrompt"></span><input type="text" id="destructivePhrase" autocomplete="off" class="form-input"></label>
            <p id="destructiveActionError" role="alert" class="alert alert-error" hidden></p>
        </div>
        <div class="modal-footer"><button id="destructiveActionCancel" type="button" class="btn btn-secondary" autofocus>Cancel</button><button id="destructiveActionAccept" type="submit" class="btn btn-danger">Confirm</button></div>
    </form>
</dialog>
@vite(['resources/css/destructive-actions.css', 'resources/js/destructive-actions.js'])
