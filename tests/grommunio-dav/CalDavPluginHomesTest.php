<?php

/*
 * SPDX-License-Identifier: AGPL-3.0-only
 * SPDX-FileCopyrightText: Copyright 2026 grommunio GmbH
 *
 * Tests for the calendar homes offered to clients.
 */

namespace grommunio\DAV;

use PHPUnit\Framework\TestCase;
use Sabre\CalDAV\Backend\BackendInterface;
use Sabre\CalDAV\CalendarHome;
use Sabre\DAV\Exception\NotFound;
use Sabre\DAV\PropFind;
use Sabre\DAV\Server;
use Sabre\DAV\SimpleCollection;
use Sabre\DAVACL\Principal;
use Sabre\DAVACL\PrincipalBackend\BackendInterface as PrincipalBackend;

/**
 * @internal
 *
 * @coversNothing
 */
class CalDavPluginHomesTest extends TestCase {
	private const PROP = '{urn:ietf:params:xml:ns:caldav}calendar-home-set';

	private $plugin;
	private $calendars;

	protected function setUp(): void {
		$this->calendars = [
			'principals/public' => [['id' => 'public:01']],
			'principals/bob@example.com' => [['id' => 'bob@example.com:01']],
			'principals/empty@example.com' => [],
		];
		$gDavBackend = $this->getMockBuilder(GrommunioDavBackend::class)->disableOriginalConstructor()->onlyMethods(['GetSharedStoreUsers', 'GetUser'])->getMock();
		$gDavBackend->method('GetUser')->willReturn('me@example.com');
		$gDavBackend->method('GetSharedStoreUsers')->willReturn(['bob@example.com', 'me@example.com', 'empty@example.com', 'gone@example.com']);
		$gCaldavBackend = $this->getMockBuilder(GrommunioCalDavBackend::class)->disableOriginalConstructor()->onlyMethods(['getCalendarsForUser'])->getMock();
		$gCaldavBackend->method('getCalendarsForUser')->willReturnCallback(function ($principalUri) {
			if (!isset($this->calendars[$principalUri])) {
				throw new NotFound($principalUri);
			}
			if ($this->calendars[$principalUri] instanceof \Throwable) {
				throw $this->calendars[$principalUri];
			}

			return $this->calendars[$principalUri];
		});
		$logger = $this->getMockBuilder(GLogger::class)->disableOriginalConstructor()->getMock();

		$server = new Server(new SimpleCollection('root'));
		$acl = $this->getMockBuilder(DAVACL::class)->onlyMethods(['getCurrentUserPrincipal'])->getMock();
		$acl->allowUnauthenticatedAccess = false;
		$acl->method('getCurrentUserPrincipal')->willReturn('principals/Me@example.com');
		$server->addPlugin($acl);
		$this->plugin = new GrommunioCalDavPlugin($gDavBackend, $gCaldavBackend, $logger);
		$server->addPlugin($this->plugin);
	}

	private function homes($path, $node) {
		$propFind = new PropFind($path, [self::PROP]);
		$this->plugin->propFind($propFind, $node);
		$value = $propFind->get(self::PROP);

		return $value === null ? null : $value->getHrefs();
	}

	private function principal($uri) {
		return new Principal($this->createMock(PrincipalBackend::class), ['uri' => $uri]);
	}

	public function testCurrentUserGetsOwnHomeFirstAndOthersWithCalendars() {
		$this->assertSame(
			['calendars/me@example.com/', 'calendars/public/', 'calendars/bob@example.com/'],
			$this->homes('principals/me@example.com', $this->principal('principals/me@example.com'))
		);
	}

	public function testOtherPrincipalsGetOnlyTheirHome() {
		$this->assertSame(['calendars/bob@example.com/'], $this->homes('principals/bob@example.com', $this->principal('principals/bob@example.com')));
	}

	public function testPublicWithoutCalendarsIsLeftOut() {
		unset($this->calendars['principals/public']);
		$this->assertSame(
			['calendars/me@example.com/', 'calendars/bob@example.com/'],
			$this->homes('principals/me@example.com', $this->principal('principals/me@example.com'))
		);
	}

	// a store failing with a non-DAV error must not break the discovery
	public function testMapiErrorsOfOtherStoresAreIgnored() {
		$this->calendars['principals/bob@example.com'] = new \TypeError('mapi_folder_gethierarchytable(): Argument #1 must be of type resource, false given');
		$this->assertSame(
			['calendars/me@example.com/', 'calendars/public/'],
			$this->homes('principals/me@example.com', $this->principal('principals/me@example.com'))
		);
	}

	public function testOwnHomeIsLeftToThePrincipal() {
		$home = new CalendarHome($this->createMock(BackendInterface::class), ['uri' => 'principals/me@example.com']);
		$this->assertNull($this->homes('calendars/me@example.com', $home));
	}

	public function testCalendarHomeIsItsOwnHomeSet() {
		$home = new CalendarHome($this->createMock(BackendInterface::class), ['uri' => 'principals/public']);
		$this->assertSame(['calendars/public/'], $this->homes('calendars/public', $home));
	}
}
