<?php

/*
 * SPDX-License-Identifier: AGPL-3.0-only
 * SPDX-FileCopyrightText: Copyright 2026 grommunio GmbH
 *
 * Refuses a calendar object whose UID is taken.
 */

namespace grommunio\DAV;

use Sabre\CalDAV\Plugin;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\Server;

/**
 * The CALDAV:no-uid-conflict precondition of RFC 4791 5.3.2.1, it names the
 * object that has the UID.
 */
class UidConflict extends Forbidden {
	private $objectUri;

	/**
	 * @param string $objectUri name of the object with the UID, in the same calendar
	 */
	public function __construct($objectUri) {
		parent::__construct('An object with this UID exists in the calendar');
		$this->objectUri = $objectUri;
	}

	public function serialize(Server $server, \DOMElement $errorNode) {
		[$calendar] = \Sabre\Uri\split($server->getRequestUri());
		$doc = $errorNode->ownerDocument;
		$href = $doc->createElementNS('DAV:', 'd:href');
		$href->appendChild($doc->createTextNode($server->getBaseUri() . \Sabre\HTTP\encodePath($calendar . '/' . $this->objectUri)));
		$conflict = $doc->createElementNS(Plugin::NS_CALDAV, 'cal:no-uid-conflict');
		$conflict->appendChild($href);
		$errorNode->appendChild($conflict);
	}
}
