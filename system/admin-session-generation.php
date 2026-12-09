<?php
// SPDX-License-Identifier: MIT
// The generation belongs to the existing protected PHP session store, not
// portable content/configuration backups or the public account token store.
require_once __DIR__.'/private-storage.php';
require_once __DIR__.'/storage-atomic.php';
function sps_admin_generation_directory(): string {
    return sps_private_mkdir(sps_data_path('temp/sessions'));
}
function sps_admin_generation_valid($value): bool {
    return is_string($value)&&preg_match('/^[a-f0-9]{64}$/D',$value)===1;
}
// Caller holds the generation lock. Missing state is distinct from invalid.
function sps_admin_generation_read(string $directory): ?string {
    $raw=sps_record_read_bytes($directory.'/admin-generation',true,null,64);
    if ($raw!==null&&!sps_admin_generation_valid($raw)) throw new RuntimeException('Invalid administrative session generation.');
    return $raw;
}
function sps_admin_generation(bool $initialize=false): ?string {
    $directory=sps_admin_generation_directory();
    $lock=sps_storage_lock($directory.'/admin-generation.lock',$initialize);
    try {
        $current=sps_admin_generation_read($directory);
        if ($current===null&&$initialize) {
            $current=bin2hex(random_bytes(32));
            sps_storage_atomic($directory.'/admin-generation',$current);
        }
        return $current;
    } finally {fclose($lock);}
}
function sps_admin_generation_matches(array $session,?string $current): bool {
    $stored=$session['generation']??null;
    return sps_admin_generation_valid($stored)&&sps_admin_generation_valid($current)&&hash_equals($current,$stored);
}
// Compare-and-rotate: a revoked session cannot rotate a newer generation.
// This affects future authorization checks, not requests already admitted.
function sps_admin_generation_rotate(string $expected): void {
    if (!sps_admin_generation_valid($expected)) throw new InvalidArgumentException('Invalid administrative session generation.');
    $directory=sps_admin_generation_directory();
    $lock=sps_storage_lock($directory.'/admin-generation.lock',true);
    try {
        if (!sps_admin_generation_matches(['generation'=>$expected],sps_admin_generation_read($directory)))
            throw new DomainException('Administrative session changed.');
        sps_storage_atomic($directory.'/admin-generation',bin2hex(random_bytes(32)));
    } finally {fclose($lock);}
}
