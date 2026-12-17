<?php

/*
 * SPDX-License-Identifier: AGPL-3.0-only
 * SPDX-FileCopyrightText: Copyright 2026 grommunio GmbH
 *
 * Tests for creating a calendar object whose UID is taken.
 */

namespace grommunio\DAV;

use PHPUnit\Framework\TestCase;
use Sabre\DAV\Server;
use Sabre\HTTP\Request;

/**
 * @internal
 *
 * @coversNothing
 */
class UidConflictTest extends TestCase {
	private $gDavBackend;
	private $backend;

	protected function setUp(): void {
		$logger = $this->getMockBuilder(GLogger::class)->disableOriginalConstructor()->getMock();
		$this->gDavBackend = $this->getMockBuilder(GrommunioDavBackend::class)->disableOriginalConstructor()->getMock();
		// the calendar has the event "a@b"
		$this->gDavBackend->method('GetObjects')->willReturnCallback(
			fn ($id, $ext, $filters) => ($filters['uid'] ?? null) === 'a@b' ? [['id' => 'a%40b', 'uri' => 'a%40b.ics']] : []
		);
		$this->backend = new GrommunioCalDavBackend($this->gDavBackend, $logger);
	}

	private static function ics(string $component, string $uid): string {
		return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:test\r\nBEGIN:{$component}\r\nUID:{$uid}\r\nDTSTAMP:20260101T000000Z\r\n" .
			"DTSTART:20260105T100000Z\r\nSUMMARY:Test\r\nEND:{$component}\r\nEND:VCALENDAR\r\n";
	}

	public function testTakenUidIsRefused(): void {
		$this->gDavBackend->expects($this->never())->method('CreateObject');

		try {
			$this->backend->createCalendarObject('cal', 'other.ics', self::ics('VEVENT', 'a@b'));
			$this->fail('created a second object with the UID');
		}
		catch (UidConflict $e) {
			$this->assertSame(403, $e->getHTTPCode());
			$server = new Server();
			$server->setBaseUri('/dav/');
			$server->httpRequest = new Request('PUT', '/dav/calendars/user/Kalender/other.ics');
			$doc = new \DOMDocument();
			$error = $doc->appendChild($doc->createElementNS('DAV:', 'd:error'));
			$e->serialize($server, $error);
			$conflict = $error->getElementsByTagNameNS('urn:ietf:params:xml:ns:caldav', 'no-uid-conflict');
			$this->assertSame(1, $conflict->length);
			// as the calendar lists the object
			$this->assertSame('/dav/calendars/user/Kalender/a%2540b.ics', $conflict->item(0)->textContent);
		}
	}

	public function testNewUidIsCreated(): void {
		// a task is not looked up by its UID
		$this->gDavBackend->expects($this->exactly(2))->method('CreateObject')->willThrowException(new \RuntimeException('created'));
		foreach ([self::ics('VEVENT', 'c@d'), self::ics('VTODO', 'a@b')] as $ics) {
			try {
				$this->backend->createCalendarObject('cal', 'new.ics', $ics);
				$this->fail('no object created');
			}
			catch (\RuntimeException $e) {
				$this->assertSame('created', $e->getMessage());
			}
		}
	}
}
