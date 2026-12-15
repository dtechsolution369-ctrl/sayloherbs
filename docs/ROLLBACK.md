# Rollback Procedure — Saylo Herbs India

## Local Development Rollback

Git checkpoints on local branches (`main` remains untouched at `cce6d44`):

- `1dea242` — Pre-refactoring baseline
- `cce6d44` — Folder separation (`public/`, `config/`, `storage/`)
- `ccc9a99` — Storefront CSS/JS modularization
- `6a9513d` — Backend modularization & security hardening

To switch back to the untouched pre-modernization branch locally (without deleting branch history):

```powershell
git checkout main
```

Pre-refactoring archives remain untouched at:
- Website archive: `D:\Pratham\Saylo\Development Archive`
- Local SQL dump: `D:\Pratham\Saylo\database backup\sayloherbs_local_pre_refactoring_2026-12-06_164321.sql`

## Production Rollback (After Future Approved Deployment)

1. Put maintenance notice in place if needed.
2. Restore the pre-deployment `public_html` (and private parent directories) from the verified production archive.
3. Restore the pre-deployment SQL dump **only if** schema/data migrations were executed and verified incompatible.
4. Clear PHP opcode cache (if enabled in Hostinger hPanel) and test `public_data`, homepage, and admin login.
5. Inspect server error logs and `storage/logs/app.log` before retrying deployment.
