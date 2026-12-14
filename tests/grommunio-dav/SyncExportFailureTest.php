<?php

/*
 * SPDX-License-Identifier: AGPL-3.0-only
 * SPDX-FileCopyrightText: Copyright 2026 grommunio GmbH
 *
 * Tests for failing ICS exports.
 */

namespace grommunio\DAV;

use PHPUnit\Framework\TestCase;
use Sabre\DAV\Exception as DAVException;
use Sabre\DAV\Exception\Forbidden;

// MAPI functions of the exporter while a test of this file runs, the calls
// are recorded in $GLOBALS['syncMapi'], otherwise the real ones
if (!function_exists(__NAMESPACE__ . '\mapi_getprops')) {
	function mapi_getprops($obj, $tags) {
		if (isset($GLOBALS['sharedStoresJson'])) {
			return $GLOBALS['sharedStoresJson'] === false ? [] : [PR_EC_WEBACCESS_SETTINGS_JSON => $GLOBALS['sharedStoresJson']];
		}

		return isset($GLOBALS['syncMapi']) ? [] : \mapi_getprops($obj, $tags);
	}
}

function mapi_wrap_importcontentschanges($wrapper) {
	if (!isset($GLOBALS['syncMapi'])) {
		return \mapi_wrap_importcontentschanges($wrapper);
	}

	return 'importer';
}

function mapi_openproperty($obj, $tag, $iid, $a, $b) {
	if (!isset($GLOBALS['syncMapi'])) {
		return \mapi_openproperty($obj, $tag, $iid, $a, $b);
	}

	return $GLOBALS['syncMapi']['exporter'];
}

function mapi_stream_create() {
	return isset($GLOBALS['syncMapi']) ? 'stream' : \mapi_stream_create();
}

function mapi_stream_write($stream, $data) {
	return isset($GLOBALS['syncMapi']) ? true : \mapi_stream_write($stream, $data);
}

function mapi_stream_seek($stream, $pos, $flags) {
	return isset($GLOBALS['syncMapi']) ? true : \mapi_stream_seek($stream, $pos, $flags);
}

function mapi_stream_read($stream, $len) {
	if (!isset($GLOBALS['syncMapi'])) {
		return \mapi_stream_read($stream, $len);
	}
	$state = $GLOBALS['syncMapi']['state'];
	$GLOBALS['syncMapi']['state'] = '';

	return $state;
}

function mapi_exportchanges_config($exporter, $stream, $flags, $importer, $restriction, $incl, $excl, $buffer) {
	if (!isset($GLOBALS['syncMapi'])) {
		return \mapi_exportchanges_config($exporter, $stream, $flags, $importer, $restriction, $incl, $excl, $buffer);
	}
	$GLOBALS['syncMapi']['flags'] = $flags;

	return $GLOBALS['syncMapi']['config'];
}

function mapi_exportchanges_getchangecount($exporter) {
	return isset($GLOBALS['syncMapi']) ? $GLOBALS['syncMapi']['count'] : \mapi_exportchanges_getchangecount($exporter);
}

function mapi_exportchanges_synchronize($exporter) {
	if (!isset($GLOBALS['syncMapi'])) {
		return \mapi_exportchanges_synchronize($exporter);
	}

	return array_shift($GLOBALS['syncMapi']['steps']);
}

function mapi_exportchanges_updatestate($exporter, $stream) {
	return isset($GLOBALS['syncMapi']) ? $GLOBALS['syncMapi']['updatestate'] : \mapi_exportchanges_updatestate($exporter, $stream);
}

if (!function_exists(__NAMESPACE__ . '\mapi_last_hresult')) {
	function mapi_last_hresult() {
		return isset($GLOBALS['syncMapi']) ? $GLOBALS['syncMapi']['hresult'] : \mapi_last_hresult();
	}
}

/**
 * @internal
 *
 * @coversNothing
 */
class SyncExportFailureTest extends TestCase {
	private $syncstate;

	protected function tearDown(): void {
		unset($GLOBALS['syncMapi']);
	}

	private function backend(array $mapi) {
		$GLOBALS['syncMapi'] = $mapi + [
			'exporter' => 'exporter',
			'config' => true,
			'count' => 0,
			'steps' => [true],
			'updatestate' => true,
			'hresult' => 0,
			'state' => 'state',
		];
		$backend = $this->getMockBuilder(GrommunioDavBackend::class)->disableOriginalConstructor()->onlyMethods(['GetMapiFolder', 'GetStoreById', 'GetCustomProperties'])->getMock();
		$backend->method('GetMapiFolder')->willReturn('folder');
		$backend->method('GetStoreById')->willReturn('store');
		$backend->method('GetCustomProperties')->willReturn([]);
		$logger = $this->getMockBuilder(GLogger::class)->disableOriginalConstructor()->getMock();
		$this->syncstate = $this->getMockBuilder(GrommunioSyncStateStore::class)->disableOriginalConstructor()->getMock();
		$this->syncstate->method('getState')->willReturn('00');
		$this->syncstate->method('getCurrentTokens')->willReturn([]);
		$syncstate = $this->syncstate;
		\Closure::bind(function () use ($logger, $syncstate) {
			$this->logger = $logger;
			$this->syncstate = $syncstate;
		}, $backend, GrommunioDavBackend::class)();

		return $backend;
	}

	public function testFailedExportIsNoEmptyChangeList() {
		$backend = $this->backend(['count' => 3, 'steps' => [false], 'hresult' => MAPI_E_CALL_FAILED]);
		$this->syncstate->expects($this->never())->method('setState');
		$this->expectException(DAVException::class);
		$backend->Sync('public:abcd', 'token', '.ics');
	}

	public function testFailedExportAfterSomeStepsThrows() {
		$backend = $this->backend(['count' => 3, 'steps' => [[3, 1], false], 'hresult' => MAPI_E_CALL_FAILED]);
		$this->expectException(DAVException::class);
		$backend->Sync('public:abcd', 'token', '.ics');
	}

	public function testExporterWithoutAccessIsForbidden() {
		$backend = $this->backend(['exporter' => false, 'hresult' => MAPI_E_NO_ACCESS]);
		$this->expectException(Forbidden::class);
		$backend->Sync('public:abcd', 'token', '.ics');
	}

	public function testFailedConfigThrows() {
		$backend = $this->backend(['config' => false, 'hresult' => MAPI_E_CALL_FAILED]);
		$this->expectException(DAVException::class);
		$backend->Sync('public:abcd', null, '.ics');
	}

	public function testFailedStateThrows() {
		$backend = $this->backend(['updatestate' => false, 'hresult' => MAPI_E_CALL_FAILED]);
		$this->syncstate->expects($this->never())->method('setState');
		$this->expectException(DAVException::class);
		$backend->Sync('public:abcd', null, '.ics');
	}

	public function testReadStatesAreExported() {
		$result = $this->backend([])->Sync('public:abcd', null, '.ics');
		$this->assertSame(SYNC_READ_STATE, $GLOBALS['syncMapi']['flags'] & SYNC_READ_STATE);
		$this->assertSame([], $result['added']);
		$this->assertFalse($result['result_truncated']);
	}

	public function testTruncatedExportIsNoFailure() {
		$result = $this->backend(['count' => 5, 'steps' => [[5, 2]]])->Sync('public:abcd', 'token', '.ics', 2);
		$this->assertTrue($result['result_truncated']);
	}
}
