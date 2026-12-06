<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Laudatio\Controller;

use OCA\Laudatio\ResponseDefinitions;
use OCA\Laudatio\Service\AccessService;
use OCA\Laudatio\Service\AuditService;
use OCA\Laudatio\Service\Presenter;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * @psalm-import-type LaudatioAuditPage from ResponseDefinitions
 */
class AuditController extends BaseOCSController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		AccessService $access,
		private AuditService $audit,
		private Presenter $presenter,
	) {
		parent::__construct($request, $userSession, $access);
	}

	/**
	 * Get the audit log, newest first
	 *
	 * @param int $limit Number of entries, 1 to 200
	 * @param int $offset Number of entries to skip
	 * @param bool $addressExports Whether to include an entry for each person of an address export; the entry for the whole export (entity type addresses, with the number of persons as entity ID) is always included
	 * @return DataResponse<Http::STATUS_OK, LaudatioAuditPage, array{}>
	 * @throws OCSForbiddenException Not a manager
	 *
	 * 200: Audit log entries returned
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/audit')]
	public function index(int $limit = 50, int $offset = 0, bool $addressExports = false): DataResponse {
		$userId = $this->currentUserId();
		$this->call(fn () => $this->access->requireManager($userId));
		$entries = $this->audit->findPage(max(1, min(200, $limit)), max(0, $offset), $addressExports);
		return new DataResponse([
			'entries' => array_map($this->presenter->auditEntry(...), $entries),
			'total' => $this->audit->count($addressExports),
		]);
	}
}
