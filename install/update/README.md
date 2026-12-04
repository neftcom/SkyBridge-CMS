# Temporary database update inventory (0.2a)

The clean installation baseline is schema 46. There are no historical core migration scripts. Future core changes use `core/000047.sql` and later; module changes use `modules/<id>/<version>.sql`. `manifest.json` pins every SQL member. A module keeps its own version and receipts. The update agent stages reviewed SQL privately and removes it after acceptance; no executable PHP belongs here. Previous CMS generations are not migration sources.
