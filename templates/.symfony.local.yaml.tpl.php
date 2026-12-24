http:
    daemon: true
    use_gzip: true

workers:
    # Watch and build CSS files using Tailwind CSS
    Tailwind:
        cmd: ['php', 'bin/console', 'tailwind:build', '--watch']
