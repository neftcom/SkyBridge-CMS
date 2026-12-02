"""Read the real PHP/PDO prerequisite; do not simulate a target runtime."""
import subprocess


def require_native_sqlite(root):
    probe = subprocess.run(['php', '-r', '''require $argv[1];
$v=cms_sqlite_version();
echo json_encode(['version'=>$v,'target'=>CMS_SQLITE_TARGET,'supported'=>cms_sqlite_supported($v)],JSON_THROW_ON_ERROR);''',
                            str(root / 'system/core/db.php')],
                           capture_output=True, text=True, check=True)
    if probe.stderr.strip():
        raise RuntimeError(probe.stderr)
    import json
    result = json.loads(probe.stdout)
    if not result['supported']:
        print('BLOCKED: native PDO SQLite requires '+result['target']+' or newer; found '+(result['version'] or 'no driver')+'.')
        raise SystemExit(1)
    return result['version']


def require_php_extension(name):
    probe = subprocess.run(['php', '-r', 'echo extension_loaded($argv[1])?"yes":"no";', name],
                           capture_output=True, text=True, check=True)
    if probe.stderr.strip() or probe.stdout not in ('yes', 'no'):
        raise RuntimeError('PHP extension probe failed: '+probe.stderr)
    if probe.stdout == 'no':
        print('BLOCKED: PHP extension '+name+' required.')
        raise SystemExit(1)
