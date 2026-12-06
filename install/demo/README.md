# Optional demonstration data (format 2)

`site.json` is a separate data package for an explicit new test-site installation, not part of the production seed. The installer validates the owner token and data format; no PHP or SQL from this JSON is executed.

| Route | Current sample content |
|---|---|
| `/` | Four widgets: forum activity, random news, latest blog entry and random gallery image. |
| `/news` | Six news records, vertically scrolling catalogue. |
| `/forum1` | One forum, three subforums, six topics, four replies. |
| `/forum2` | Two independent forums at one address, each with three subforums, six topics and four replies. |
| `/blog` | Six entries, three replies, blog and compact list of the same entries, RSS/JSON Feed. |
| `/gallery` | Eight entries, four test PNG images, four replies, grid and horizontal card view of the same entries. |

Install into a new site in one transaction. Images use the common media store; rollback removes uncommitted changes. Do not overwrite an initialized site. Check with `php tests/demo-site.php` in the isolated acceptance environment.
