<?php

use Illuminate\Support\Facades\DB;

describe('sqlite', function () {
    it('runs in WAL mode, so reads go on while a write runs', function () {
        expect(DB::selectOne('PRAGMA journal_mode')->journal_mode)->toBe('wal');
    });

    it('waits 5 seconds for the write lock before failing', function () {
        expect(DB::selectOne('PRAGMA busy_timeout')->timeout)->toBe(5000);
    });

    it('syncs to disk in NORMAL mode', function () {
        expect(DB::selectOne('PRAGMA synchronous')->synchronous)->toBe(1);
    });
});
