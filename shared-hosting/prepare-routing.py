"""Prepare a new local routing file from an inspected cPanel snapshot. No hosting I/O."""
from pathlib import Path
import sys


def prepare(previous, output):
    original = previous.read_bytes()
    lines = [line.strip() for line in original.decode('utf-8').splitlines()
             if line.strip() and not line.lstrip().startswith('#')]
    if lines != ['Options -Indexes', '<IfModule mime_module>',
                 'AddHandler application/x-httpd-ea-php83 .php .php8 .phtml', '</IfModule>']:
        raise ValueError('Hosting directives changed. Reconcile the release snapshot.')
    routes = Path(__file__).with_name('public').joinpath('.htaccess').read_bytes()
    with output.open('xb') as stream:
        stream.write(original + b'\n' + routes)


if __name__ == '__main__':
    prepare(Path(sys.argv[1]), Path(sys.argv[2]))
