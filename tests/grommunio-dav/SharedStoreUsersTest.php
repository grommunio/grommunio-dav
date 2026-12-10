<?php

/*
 * SPDX-License-Identifier: AGPL-3.0-only
 * SPDX-FileCopyrightText: Copyright 2026 grommunio GmbH
 *
 * Tests for reading the stores opened in grommunio-web.
 */

namespace grommunio\DAV;

use PHPUnit\Framework\TestCase;

// the settings of grommunio-web while a test of this file runs
if (!function_exists(__NAMESPACE__ . '\mapi_getprops')) {
	function mapi_getprops($obj, $tags) {
		if (isset($GLOBALS['sharedStoresJson'])) {
			return $GLOBALS['sharedStoresJson'] === false ? [] : [PR_EC_WEBACCESS_SETTINGS_JSON => $GLOBALS['sharedStoresJson']];
		}

		return isset($GLOBALS['syncMapi']) ? [] : \mapi_getprops($obj, $tags);
	}
}

/**
 * @internal
 *
 * @coversNothing
 */
class SharedStoreUsersTest extends TestCase {
	protected function tearDown(): void {
		unset($GLOBALS['sharedStoresJson']);
	}

	private function users($json, $root = 'grommunio') {
		$GLOBALS['sharedStoresJson'] = is_array($json) ? json_encode(['settings' => [$root => ['v1' => ['contexts' => ['hierarchy' => ['shared_stores' => $json]]]]]]) : $json;
		$backend = $this->getMockBuilder(GrommunioDavBackend::class)->disableOriginalConstructor()->onlyMethods(['GetStore', 'GetUser'])->getMock();
		$backend->method('GetStore')->willReturn('store');
		$backend->method('GetUser')->willReturn('me@example.com');

		return $backend->GetSharedStoreUsers();
	}

	public function testCalendarAndTaskStores() {
		$this->assertSame(['bob@example.com', 'carol@example.com'], $this->users([
			bin2hex('bob@example.com') => ['calendar' => ['folder_type' => 'calendar', 'show_subfolders' => false]],
			strtoupper(bin2hex('Carol@example.com')) => ['todo' => ['folder_type' => 'todo']],
		]));
	}

	public function testWholeStore() {
		$this->assertSame(['bob@example.com'], $this->users([bin2hex('bob@example.com') => ['all' => ['folder_type' => 'all']]]));
	}

	public function testOtherFolderTypesAreSkipped() {
		$this->assertSame([], $this->users([
			bin2hex('bob@example.com') => ['inbox' => ['folder_type' => 'inbox'], 'contact' => ['folder_type' => 'contact']],
			bin2hex('dave@example.com') => [],
		]));
	}

	public function testLegacyRoot() {
		$this->assertSame(['bob@example.com'], $this->users([bin2hex('bob@example.com') => ['calendar' => ['folder_type' => 'calendar']]], 'zarafa'));
	}

	public function testDuplicatesAreMerged() {
		$this->assertSame(['bob@example.com'], $this->users([
			bin2hex('bob@example.com') => ['calendar' => ['folder_type' => 'calendar']],
			bin2hex('BOB@example.com') => ['todo' => ['folder_type' => 'todo']],
		]));
	}

	public function testMalformedSettings() {
		$this->assertSame([], $this->users(false));
		$this->assertSame([], $this->users('not json'));
		$this->assertSame([], $this->users('"string"'));
		$this->assertSame([], $this->users(json_encode(['settings' => ['grommunio' => ['v1' => ['contexts' => ['hierarchy' => ['shared_stores' => 'x']]]]]])));
		$this->assertSame([], $this->users([
			'xyz' => ['calendar' => ['folder_type' => 'calendar']],
			'abc' => ['calendar' => ['folder_type' => 'calendar']],
			bin2hex('bob@example.com') => 'calendar',
			bin2hex('carol@example.com') => ['calendar', 42, null],
		]));
	}

	public function testUnopenableStore() {
		$GLOBALS['sharedStoresJson'] = false;
		$backend = $this->getMockBuilder(GrommunioDavBackend::class)->disableOriginalConstructor()->onlyMethods(['GetStore', 'GetUser'])->getMock();
		$backend->method('GetStore')->willReturn(false);
		$this->assertSame([], $backend->GetSharedStoreUsers());
	}
}
