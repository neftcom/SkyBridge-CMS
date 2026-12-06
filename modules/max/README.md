# MAX — 0.2.0-dev.2

An independent application package using the common messaging connection, network profile, discussion writer, identity records, scheduler and delivery receipts. The existing channel publication controller remains in use. No Telegram module import, second forum database or new schema is introduced.

## Setup

1. Configure the MAX bot token in Core → Messaging Connections, and the outbound route in Network Connections. Use a valid primary HTTPS site origin on port 443, with a trusted certificate. Do not disable TLS checks.
2. In MAX → Forum, explicitly enable the local receiver and register the webhook. The server verifies the bot with GET /me, checks existing subscriptions, and registers only its own fixed endpoint with a random protected secret and message_created events. A foreign endpoint or different event set is not overwritten; a subscription with unknown local ownership must be reconciled by the owner. The status check confirms registration, not actual inbound delivery. Disable locally to stop acceptance even when remote MAX is unreachable. The explicit remote unsubscribe removes only a known owned subscription; resolve the old subscription before changing its bot or site origin.
3. Add the bot to a dedicated existing group as administrator with read_all_messages. Enter the exact group ID, public CMS forum placement ID and root topic material ID. Inform members of external mirroring and verify the rights. The website remains authoritative; one group maps to one topic, not a simulated nested topic.
4. The owner verifies the website account holder's identity and consent, then issues a one-time pairing code for their exact MAX user ID. Give the command privately; the specified user sends it to the bot within 15 minutes. A username is not authorization. The private command /forumunlink or owner revocation stops the link.
5. The authenticated HTTPS POST webhook verifies X-Max-Bot-Api-Secret before parsing, accepts only the new message event, and acknowledges after the canonical transaction. Unlinked senders, bot echoes, forwards, nontext attachments, commands in groups, channel events and unknown parents do not create forum replies. The shared writer enforces current account, public placement, permissions, rate policy and moderation.
6. The existing MAX delivery worker also sends new public forum replies through the common bridge executor and assigned network route. It sends a linked excerpt and a known parent using the exact message ID. Before sending, the bot/group and source are revalidated. A confirmed pre-send failure leaves the reply eligible; a definite rejection or an ambiguous send is held for explicit owner reconciliation. The original source is not resent to the same bot. Local or remote revocation does not recall messages already delivered.

## Verification and further work

Run `php tests/max-forum-format.php`: 59 isolated payload, identity, parent, group membership and subscription checks passed under PHP 8.4.24. Test the actual HTTPS endpoint, token lifecycle, native PDO SQLite, provider response formats and real cross-provider exchange in a configured installation. The existing shared native discussion fixture and deployment gate are not a substitute for live MAX acceptance. No server deployment or signed release is claimed.

Production receiving uses webhook, not Long Polling. Channel comments, nested topics, automated group/topic lifecycle, attachments, edit/delete, self-service identity linking, retention, recovery of delayed parents, large discussions and real delivery/backup acceptance remain in the [development plan](../../docs/development-plan.md).

Official contracts: [subscriptions](https://dev.max.ru/docs-api/methods/POST/subscriptions), [unsubscribe](https://dev.max.ru/docs-api/methods/DELETE/subscriptions), [message](https://dev.max.ru/docs-api/objects/Message), [send](https://dev.max.ru/docs-api/methods/POST/messages), [updates](https://dev.max.ru/docs-api/objects/Update).
