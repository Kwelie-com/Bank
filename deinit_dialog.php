<?php
require_once(PUBLIC_PATH . 'components/form_component.php');
?>
<h2>Bank Module Deactivation</h2>
<p style="color:red; font-weight:bold;">WARNING: Deactivating this module will remove its menu items and roles from the system.</p>
<form id="dynamic-deinit-form">
    <div style="margin-bottom: 15px;">
        <?php renderCheckbox('keep_layouts', 'Keep all Bank Statement document layouts? (e.g., Default_Bank_Statement.layout)', true); ?>
        <small style="display:block; margin-left: 25px;">If unchecked, all `.layout` files associated with the Bank module will be deleted from `public/documents`.</small>
    </div>

    <div class="button-group" style="justify-content: flex-end; margin-top: 20px;">
        <button type="button" class="button close-modal-btn">Cancel</button>
        <button type="submit" class="button delete-button">Confirm Deactivation</button>
    </div>
</form>
