1. **You:** Type or change an address (RMM, Comet, UniFi, AI, backup storage, sign-in provider) and save (backup storage: or test) → go to step 2.
2. **RivetMSP:** Same as the address already stored? → yes (not for the sign-in provider): go to step 6; no: go to step 3.
3. **RivetMSP:** Does the host name end with a dot? (security check) → yes: go to step 7; no: go to step 4.
4. **RivetMSP:** Is the address well formed (https only for RMM, UniFi, sign-in provider), does it resolve, and are all its addresses public (switch off) or anything except the never-allowed ranges (switch on)? (security check) → no: go to step 7; yes: go to step 5.
5. **RivetMSP:** Is any address link-local, cloud metadata, multicast or reserved (sign-in provider: also this server's loopback)? Never allowed, switch or not (security check) → yes: go to step 7; no: go to step 6.
6. **RivetMSP:** Address and switch are saved → go to step 8.
7. **RivetMSP:** Refused with a fixed message; nothing is saved (sign-in provider: only when the provider is switched on; when it is saved as off, the settings are saved with a warning)
8. **RivetMSP:** Later, a request to this address: is it the sign-in provider (or a backup upload)? → yes: go to step 9; no: go to step 10.
9. **RivetMSP:** Sign-in provider: check the address again, refuse this server's own loopback, connect only to the checked addresses. Backup upload: only the bucket-prefixed host is checked again, no pinning (security check) → go to step 11.
10. **RivetMSP:** Connect to the stored address as is; the save-time check is not repeated → go to step 11.
11. **Other server:** The integration's server answers (outside service)
