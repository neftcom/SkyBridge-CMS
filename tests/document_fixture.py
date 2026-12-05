"""Test data setup only. Insert an owned current document and its metadata atomically.

The fixture's VALUES expressions describe a logical document, not a physical
production table. All persisted constraints are those of the deployed DDL.
"""
import re

def insert_document(db, sql, args=()):
    m = re.fullmatch(r'INSERT INTO (core_pages|core_content_entries)\s*\(([^)]+)\)\s*VALUES\s*(\(.*\))', sql.strip(), re.S | re.I)
    if not m:
        raise ValueError('Invalid document fixture statement')
    table, columns, values = m.groups()
    columns = [c.strip() for c in columns.split(',')]
    body_col, key = ('body_json','uid') if table == 'core_pages' else ('body','entry_id')
    row = dict(zip(columns, db.execute(f'WITH fixture({",".join(columns)}) AS (VALUES{values}) SELECT * FROM fixture', args).fetchone()))
    body = row.pop(body_col)
    subject = row[key]
    if table == 'core_pages':
        row['document_subject'] = subject
    db.execute('SAVEPOINT fixture_document')
    try:
        result = db.execute(f'INSERT INTO {table}({",".join(row)}) VALUES({",".join("?" for _ in row)})', tuple(row.values()))
        db.execute('INSERT INTO core_content_documents(subject,body) VALUES(?,?)', (subject,body))
        db.execute('RELEASE fixture_document')
        return result
    except BaseException:
        db.execute('ROLLBACK TO fixture_document')
        db.execute('RELEASE fixture_document')
        raise
