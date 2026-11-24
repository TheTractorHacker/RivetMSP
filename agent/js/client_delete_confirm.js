// Force the user to correctly type the client name to be deleted before activating the button to delete a client.
// A client with a financial record also needs the "I understand the financial history will be destroyed" box ticked (MSP-TENANT-1 r2 / MSP-MONEY-3):
// the confirm_ledger_delete=1 parameter is added to the link only while that box is ticked.
function validateClientNameDelete(client_id) {
    var typed = document.getElementById("clientNameProvided" + client_id);
    var expected = document.getElementById("clientName" + client_id);
    var button = document.getElementById("clientDeleteButton" + client_id);
    if (!typed || !expected || !button) { return; }
    var ack = document.getElementById("clientLedgerAck" + client_id);
    var needsAck = button.dataset.ledgerParam === "1";
    var acked = !needsAck || (ack && ack.checked);
    var base = button.getAttribute("href").replace(/&confirm_ledger_delete=1/g, "");
    button.setAttribute("href", needsAck && acked ? base + "&confirm_ledger_delete=1" : base);
    button.className = (typed.value === expected.value && acked) ? "btn btn-danger btn-lg px-5" : "btn btn-danger btn-lg px-5 disabled";
}
document.addEventListener('keyup', function (e) {
    var el = e.target.closest && e.target.closest('.js-validate-client-delete');
    if (el) { validateClientNameDelete(el.dataset.clientId); }
});
document.addEventListener('change', function (e) {
    var el = e.target.closest && e.target.closest('.js-validate-client-delete');
    if (el) { validateClientNameDelete(el.dataset.clientId); }
});
