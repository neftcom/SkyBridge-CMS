# Protected site updates

Use only a qualified published baseline and compatible target; this is not a migration mechanism for cancelled development schemas. The normal operator path uses the reviewed folder package and the site maintenance UI. For protected code deployment, the updater is a separate host service, not a PHP web subprocess with root privileges.

## Trust and role separation

A root operator enrolls a profile outside DocumentRoot (root-owned mode 0600), root-owned state mode 0700, explicit site path, dedicated service, PHP/OpenSSL CLI, code/data/database/web UID/GID and all external writers. No shared unrestricted sudo, web-controlled command/path or issuer private key on host. Keep code read-only to web; data/DB have their own permissions. The Unix socket determines peer UID via SO_PEERCRED; a request is only status/check/apply with build and SHA-256. Actual owner password, CSRF, origin and session are checked separately in the UI. The service downloads fixed HTTPS channel and verifies pinned Ed25519 release signature, exact archive filename, size, hash and strictly higher build; normal release signature never grants arbitrary root execution. Privileged updater files have a separate agent key, trust generation, signed fixed inventory and stable supervisor slot verification. Trust rotation is an independently authorized, monotonic signed operation. Never trust a key supplied by an unverified ZIP.

## Commands and application

`system/cli/update-agent-contract.py` validates a host-specific profile. Read the actual help and prepare the profile with `--site`, `--state`, `--php`, `--openssl`, `--key`, `--service`, `--web-user` and `--web-group`. On a disposable supported site, enroll with:

```sh
python3 -I system/cli/update-agent.py install --config /private/agent.json --baseline /private/source-folder.zip --sha256 TRUSTED_SHA256
```

Only a root operator with separately qualified baseline may queue the pinned first transition (`queue-bootstrap --config PROFILE --bundle ZIP --build BUILD --sha256 SHA256`); optional previous installer requires exact verified `--previous-installer` and `--previous-sha256`. Bootstrap is unavailable to the web socket, not a fallback for invalid channel signature and cannot update root-agent code. Ordinary subsequent updates use the signed channel. Review exact options with `--help`; use `status --config PROFILE` on the enrolled service. Separate private keys are required for signing, never in the repository. `docs/tools/sign-update-channel.py` and `docs/tools/sign-agent-control.py` are operator-side signing tools.

## Release identity transition

New source and installation packages carry version and build in the two lines of `VERSION`. The old split build file is absent. Current targets are checked against the signed offer through the shared identity parser. An independently verified historical baseline or previous installer can still be identified using its archived split metadata. An already deployed privileged updater/supervisor from before this format change cannot be assumed to recognize the new package. Before publishing, qualify a separately authorized operator upgrade of the privileged verifier/supervisor (or a signed transitional release using the old layout) with the previous published baseline. Never weaken the pinned signature/inventory checks or overwrite an enrolled updater from the web process. Published archives and trust metadata remain unchanged.

## Transaction and recovery

Independently verify downloaded package, source/target schema and installed inventory, reserve durable request, stop dedicated PHP-FPM and declared writers before coherent DB and file checkpoint, stage code and upgrade plan in private state, verify new code/schema and actual service start. Persist the transaction journal before switching, record commit before reopening. Recover interrupted pre-commit operations to exact old code/DB; after commit finalize receipt rather than restore over new writes. `accepted` means transaction completed, `rolled_back` means verified prior state, `recovery_required` keeps site closed until explicit recovery. Unknown external writers are not automatically isolated. Separate code/DB/files and retained checkpoints; do not unpack over user data. Self-update selects a verified slot through the stable supervisor and rolls back only under the signed trust contract.

Qualification: exact source/target bundle, actual systemd/FPM/HTTPS, owner initiation, disconnect/reconnect, signature/hash rejection, invalid slot and restart, SIGKILL/reboot before and after commit, no duplicate apply or automatic rollback of changed live DB. Use tests/update-agent-contract.py, update-agent-executor.py, update-agent-lifecycle.py, update-agent-bootstrap.py and current [acceptance stand](acceptance-stand.md). Actual host enrollment and signed transitions require a dedicated supported test site.

The FastCGI probe, socket-peer verification and bounded record transport are implemented in the existing pinned executor and re-exported by the agent entrypoint. The privileged component list, signatures, peer/unit checks and protocol remain unchanged. The downloadable folder retains its established six-member outer archive; the build tool assembles the reviewed launcher sources into the existing signed package member. No new trusted component or relaxed member check is required. Any changed agent bytes still need the independent privileged signing/upgrade approval and native systemd/FPM qualification before deployment.
