1. **Administrator:** Turn on Security, then Provider connections and findings, then Wazuh or ClamAV (Endpoint agent, Security module) → go to step 2.
2. **RivetMSP:** Is the parent switch on, and the tool's own switch too? → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** Nothing runs: no menu entry, no page, no scheduled work, no database write
4. **Administrator:** Save the client's Wazuh connection (password sealed); enrolled computers need the agent with ClamAV jobs and ClamAV installed → go to step 5.
5. **Tool:** Wazuh manager answers health and counts; ClamAV on the computer answers a signed job at its next check-in (outside service) → go to step 6.
6. **RivetMSP:** Keep health, device state, one summary finding per Wazuh agent and kind, ClamAV findings, quarantine records and job history (stored data) → go to step 7; go to step 11.
7. **Technician:** Read Overview, Findings, Threat detections, Quarantine, Scan history or a computer's Security tab (stored rows, no call to the tool) → go to step 8.
8. **RivetMSP:** Acknowledge, resolve, ignore, quarantine or scan: does RivetCore allow it (switch, device view, client scope, security.manage)? (security check) → no: go to step 9; yes: go to step 10.
9. **RivetMSP:** Refused with a sentence; nothing changes
10. **RivetMSP:** A status changes at once; a scan or quarantine action is queued as a signed job and the record updates when the computer confirms
11. **RivetMSP:** An open high or critical finding, or an unhealthy connection, raises one alert; it resolves when the condition clears
