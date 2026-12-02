"""Runs every integration test file in its own PHPUnit process (parallel) with the
branch-coverage collector (prepend.php). usage: python run.py <raw dir> [workers] [test path substring ...]"""
import concurrent.futures, glob, os, subprocess, sys, time

root = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
raw = os.path.abspath(sys.argv[1])
workers = int(sys.argv[2]) if len(sys.argv) > 2 else 20
only = [a.replace(os.sep, '/') for a in sys.argv[3:]]
php = os.environ.get('COVERAGE_PHP', 'php')  # a PHP with Xdebug 3
files = sorted(f for f in glob.glob(os.path.join(root, 'tests', 'integration', '**', '*Test.php'), recursive=True) if not only or any(o in f.replace(os.sep, '/') for o in only))
env = dict(os.environ, XDEBUG_MODE=os.environ.get('XMODE', 'coverage'), COV_OUT=raw)
os.makedirs(raw, exist_ok=True)


def run(f):
    t = time.time()
    p = subprocess.run([php, '-d', 'memory_limit=-1', '-d', 'auto_prepend_file=' + (os.path.join(root, 'tests', 'coverage-branches', 'prepend.php') if env['XDEBUG_MODE'] != 'off' else ''),
                        os.path.join(root, 'tests', 'phpunit.phar'), '-c', os.path.join(root, 'phpunit.integration.xml.dist'),
                        '--exclude-group', 'theme-particles', f], cwd=root, capture_output=True, text=True, env=env)
    lines = [l for l in p.stdout.splitlines() if l.strip()]
    return f, time.time() - t, p.returncode, (lines[-1] if lines else p.stderr[-300:])


start = time.time()
with concurrent.futures.ThreadPoolExecutor(workers) as ex:
    for f, dt, rc, last in sorted(ex.map(run, files), key=lambda r: -r[1]):
        print(f'{dt:7.1f}s rc={rc} {os.path.relpath(f, root)} :: {last}', flush=True)
print(f'total {time.time() - start:.1f}s')
