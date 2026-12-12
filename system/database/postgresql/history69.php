<?php
// SPDX-License-Identifier: MIT
// Immutable physical fixture source from c1a52d8269eb3610d7c46dbdebdc81767b442faa.
// The archived changed fragments and unchanged current source pins reproduce
// the historical plan digest. They do not enable historical site bootstrap.
function cms_pg_history69_pins(): array {
    return [
        'modules/ai-chat/module.json'=>'f50a49f591b8e5fb2870d39eada6ee55575fc666',
        'modules/ai-chat/schema-postgresql.sql'=>'ca081caa5f03f872a26181334d8a3c8e95b336b2',
        'modules/ai-chat/schema.sql'=>'ff0a43f743805c6a4720493fc3c4d6543c62e95e',
        'modules/astro-calculations/module.json'=>'20c9065e76b72aad64a289cd0d9abef24ea06fc1',
        'modules/astro-calculations/schema-postgresql.sql'=>'1cd985abc4708e1bdac90adc800c388dc0d903a4',
        'modules/astro-calculations/schema.sql'=>'2bd9cdfc4e2761ddd8f512e2395ae479356a3335',
        'modules/astro-calendar/module.json'=>'089b5d8c740f5048d85cba553eca0d097076a0ca',
        'modules/astro-interpretation/module.json'=>'e231f21fa40117137f853b7f26c65b82a74eeb47',
        'modules/astro-interpretation/schema-postgresql.sql'=>'dd932bb1174d5808722b5b45a38fd4055bec0bce',
        'modules/astro-interpretation/schema.sql'=>'f9cdc1c20abc1fb0a4d7c1d31749441759d7b9cb',
        'modules/avatars/module.json'=>'2fed11a4a6d6b48268c1bff789422caed7ae9c2b',
        'modules/contact-inbox/module.json'=>'7a581b8f6dd7c070688cc7ffa4430b92ea2460b4',
        'modules/feeds/module.json'=>'f61c47afafdd58dae128aa638fea80ff22c5249c',
        'modules/max/module.json'=>'bef7167f9c1853e6ccfd1568313e83d4abcb2a40',
        'modules/news-digest/module.json'=>'d8d3c0a361276e7e199b63f80878643a9dd946b3',
        'modules/payments/module.json'=>'a551c3fd8e4d4c96b1cd2384b15930bb90b34a4f',
        'modules/payments/schema-postgresql.sql'=>'2030f0067c7964b4af4017809e4d60ed46931e0d',
        'modules/payments/schema.sql'=>'8af7efeb3d556660c0dc7c90d0a70e06ffbd8007',
        'modules/site-diagnostics/module.json'=>'eec3266f1bd5627287e8878b4da7220087a1e304',
        'modules/sitemap/module.json'=>'18c8f0b36df40cae98abe43e8e434f2ab62e7d02',
        'modules/sitemap/schema-postgresql.sql'=>'d8f6bee7e8778cd0c4e1d152f70b63e84124447f',
        'modules/sitemap/schema.sql'=>'36165aab08df2531a55b36cb06afde3672d1ffde',
        'modules/telegram/module.json'=>'4ddd1083eafc675acf610175a6a70ae6c3f1dc72',
        'modules/text-library/module.json'=>'4c3eb94645d3f0f15dcdf6309e1049fd75b11f25',
        'modules/text-library/schema-postgresql.sql'=>'8d0e6eba73479fe9c99f5d822bfed231603da53b',
        'modules/text-library/schema.sql'=>'b120edacaf3e94684430660853aca11554f17bf8',
        'modules/veda/module.json'=>'f57ad68af78aaa0b14fee245820a2a2a806a549d',
        'system/core/module-store.sql'=>'fa379fdf86a41802cc323991bb99c4a0ceb53c1c',
        'system/database/postgresql/access.sql'=>'3cba3d2a58e01c88c3df5abed9ff6de62637f470',
        'system/database/postgresql/content-page-triggers.sql'=>'27c371abb900d1f7f9ab4d32074cbd54ef1153f7',
        'system/database/postgresql/content-triggers.sql'=>'5ebff25f8bc9a3068eec8767348984efc6ffe649',
        'system/database/postgresql/content.sql'=>'3351584934927026721efd56974f5496dd3e12dc',
        'system/database/postgresql/foundation.sql'=>'ec818c967180c646b9cb0645101d2f6863e1a19f',
        'system/database/postgresql/json.sql'=>'36cc954b51880aa944bf589db39fac7047ace2a0',
        'system/database/postgresql/paid-entitlements.sql'=>'5d6a69409acfb71d298d97ef98730f41943d9a19',
        'system/database/postgresql/records.sql'=>'d380361db3860c650178d2ac9d2f060d9bd9355e',
        'system/database/postgresql/scheduler.sql'=>'36593e22a07e1260e6c816d81b5fe1b6c1fa5592',
        'system/database/postgresql/workspaces.sql'=>'2ef5ed3dc2100dc2f98c2b2893aa74771bafbf85',
        'system/database/title-index-postgresql.sql'=>'5edb4edef8589af500ed61725bd43094553a9b9d',
    ];
}

// Reviewed successor is limited to the exact Payments manifest whose changes
// are presentation-only. Historical pins and all physical/logical SQL checks
// remain intact. No generic version, schema or digest substitution is allowed.
function cms_pg_history69_manifest_compatible(string $path,string $blob): bool {
    return $blob===(cms_pg_history69_pins()[$path]??null)||
        ($path==='modules/payments/module.json'&&$blob==='ccb50e4a371c17a1d4add246b430e625699bd48a');
}
