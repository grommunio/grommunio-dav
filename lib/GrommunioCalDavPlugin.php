<?php

/*
 * SPDX-License-Identifier: AGPL-3.0-only
 * SPDX-FileCopyrightText: Copyright 2026 grommunio GmbH
 *
 * CalDAV plugin offering the public calendars and the calendars shared with
 * the user as additional calendar homes.
 */

namespace grommunio\DAV;

use Sabre\CalDAV\CalendarHome;
use Sabre\CalDAV\Plugin;
use Sabre\DAV\INode;
use Sabre\DAV\PropFind;
use Sabre\DAV\Xml\Property\LocalHref;
use Sabre\DAVACL\IPrincipal;

class GrommunioCalDavPlugin extends Plugin {
	/**
	 * Constructor.
	 *
	 * @param GrommunioDavBackend    $gDavBackend
	 * @param GrommunioCalDavBackend $gCaldavBackend
	 * @param GLogger                $logger
	 */
	public function __construct(
		protected $gDavBackend,
		protected $gCaldavBackend,
		protected $logger,
	) {}

	/**
	 * Adds the public calendars and the calendars of other users the user
	 * opened in grommunio-web as further calendar homes of the user.
	 * The own home stays first, scheduling uses it.
	 *
	 * Calendar homes of others name themselves as calendar-home-set, so
	 * clients find their calendars when such a home is entered as URL.
	 */
	public function propFind(PropFind $propFind, INode $node) {
		$prop = '{' . self::NS_CALDAV . '}calendar-home-set';
		$current = $this->server->getPlugin('acl')->getCurrentUserPrincipal();
		if ($node instanceof IPrincipal) {
			$principalUrl = $node->getPrincipalUrl();
			if ($current !== null && strcasecmp($principalUrl, $current) == 0) {
				$propFind->handle($prop, function () use ($principalUrl) {
					$home = $this->getCalendarHomeForPrincipal($principalUrl);
					if ($home === null) {
						return null;
					}

					return new LocalHref(array_merge([$home . '/'], $this->getOtherHomes($principalUrl)));
				});
			}
		}
		// the own home is left to the principal, which lists all homes
		elseif ($node instanceof CalendarHome && ($current === null || strcasecmp($node->getOwner(), $current) != 0)) {
			$propFind->handle($prop, fn () => new LocalHref($propFind->getPath() . '/'));
		}
		parent::propFind($propFind, $node);
	}

	/**
	 * Returns the homes of the public store and of shared stores with at
	 * least one calendar the user can read.
	 *
	 * @param string $principalUrl
	 *
	 * @return array
	 */
	private function getOtherHomes($principalUrl) {
		try {
			$users = $this->gDavBackend->GetSharedStoreUsers();
		}
		catch (\Throwable $e) {
			$this->handled($e);
			$this->logger->warn("Unable to read the shared stores: %s", $e->getMessage());
			$users = [];
		}
		$own = strtolower(basename($principalUrl));
		$homes = [];
		foreach (array_unique(array_merge(['public'], $users)) as $user) {
			if ($user === $own || strcasecmp($user, $this->gDavBackend->GetUser()) == 0) {
				continue;
			}

			try {
				if (empty($this->gCaldavBackend->getCalendarsForUser('principals/' . $user))) {
					continue;
				}
			}
			catch (\Throwable $e) {
				$this->handled($e);
				$this->logger->debug("No calendars of %s: %s", $user, $e->getMessage());

				continue;
			}
			$homes[] = self::CALENDAR_ROOT . '/' . $user . '/';
		}

		return $homes;
	}

	/**
	 * Marks a MAPI exception as handled.
	 *
	 * @param \Throwable $e
	 */
	private function handled($e) {
		if ($e instanceof \MAPIException) {
			$e->setHandled();
		}
	}
}
