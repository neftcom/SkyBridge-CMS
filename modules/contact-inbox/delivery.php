<?php
require_once __DIR__.'/queue.php';
return static fn(): ?string=>sps_contact_next();
