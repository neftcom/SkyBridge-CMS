#!/usr/bin/env python3
"""Check only the dedicated CMS pool admission from PHP-FPM -tt output."""
import re
import sys

KEY = 'CMS_VISUALIZER_CANDIDATE'


def verify(lines, build):
    if not re.fullmatch(r'[0-9]{11}',build):
        raise ValueError('Invalid candidate build')
    pool = None
    cms = 0
    values = []
    for line in lines:
        # FPM logs one NOTICE per configuration entry. Accept the dated
        # normal log prefix or a plain NOTICE, never arbitrary secret text.
        match = re.fullmatch(r'(?:\[[^\]\r\n]+\]\s+)?NOTICE:\s*(.*?)\s*',line.rstrip('\r\n'))
        if not match:
            continue
        entry = match[1]
        section = re.fullmatch(r'\[([^\[\]]+)\]',entry)
        if section:
            pool = section[1]
            if pool == 'cms':
                cms += 1
            continue
        value = re.fullmatch(r'env\['+KEY+r'\]\s*=\s*(.*)',entry)
        if pool == 'cms' and value:
            values.append(value[1].strip())
    if cms != 1 or values != [build]:
        # Other FPM configuration entries may contain credentials. Never
        # report their contents, even when validation fails.
        raise ValueError('Effective CMS pool admission differs from the reviewed build')


if __name__ == '__main__':
    try:
        if len(sys.argv)!=2:
            raise ValueError('Expected one candidate build')
        verify(sys.stdin,sys.argv[1])
    except ValueError as exc:
        sys.exit('FPM_ADMISSION_REFUSED: '+str(exc))
    print('FPM_EFFECTIVE_ADMISSION=PASS build='+sys.argv[1])
