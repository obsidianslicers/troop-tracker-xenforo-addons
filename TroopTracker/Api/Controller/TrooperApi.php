<?php

namespace ObsidianSlicers\TroopTracker\Api\Controller;

use XF\Mvc\ParameterBag;
use XF\Api\Mvc\Reply\ApiResult as ApiResultReply;

/**
 * TroopTracker Mobile API controller
 *
 * Public endpoints – caller must be logged in via a standard XF session:
 *
 *   GET  /api/trooper-api/block-user?blocked_id=Y
 *   GET  /api/trooper-api/report-post?post_id=X&message=...
 *
 * Needs only the API key:
 *
 *   GET  /api/trooper-api/version
 *   POST /api/trooper-api/event-cache   event_id=N  (clears what the forum cached about event N)
 *   POST /api/trooper-api/trooper-style user_id=N&theme=sith  (a trooper's theme picked on the tracker)
 *
 * The acting user is always \XF::visitor() (the authenticated session user
 * or the API user resolved from XF-Api-Key / XF-Api-User headers).
 */
class TrooperApi extends \XF\Api\Controller\AbstractController
{
    public function checkCsrfIfNeeded($action, ParameterBag $params): void
    {
        // intentionally left empty — mobile clients won't have a CSRF token
    }

    protected function preDispatchController($action, ParameterBag $params): void
    {
        parent::preDispatchController($action, $params);

        // Troop Tracker asks for the version with just the API key, to see which features the forum supports.
        if (stripos($action, 'version') !== false) {
            return;
        }

        // Troop Tracker clears an event's cached box with its super user API key; a member's own
        // key or a guest key can't
        if (stripos($action, 'eventcache') !== false
            || stripos($action, 'trooperstyle') !== false
            || stripos($action, 'threadprefixes') !== false
        ) {
            $key = \XF::apiKey();

            if (!$key || $key->key_type !== 'super') {
                throw $this->exception($this->noPermission());
            }

            return;
        }

        if (!\XF::visitor()->user_id) {
            throw $this->exception(
                $this->apiResult(['error' => 'You must be logged in.'])
            );
        }
    }

    /**
     * POST event-cache: Troop Tracker saved a change to one event (a sign-up, a cancellation, a
     * status change or an edit), so the forum drops what it cached about that event and its live
     * box shows the change on the next page view. Only ever one event; nothing else is cleared.
     */
    public function actionPostEventCache(ParameterBag $params): \XF\Mvc\Reply\AbstractReply
    {
        $eventId = $this->filter('event_id', 'uint');

        if (!$eventId) {
            return $this->apiError('event_id is required.', 'event_id_required', [], 400);
        }

        $cleared = \ObsidianSlicers\TroopTracker\Service\TrackerApi::clearEvent($eventId);

        return $this->apiSuccess(['cleared' => $cleared]);
    }

    /**
     * POST thread-prefixes: the Open, Full, Cancelled and Completed prefixes for event threads,
     * made if they don't exist yet and allowed in the forums given as node_ids[].
     */
    public function actionPostThreadPrefixes(ParameterBag $params): \XF\Mvc\Reply\AbstractReply
    {
        $nodeIds = $this->filter('node_ids', 'array-uint');

        return $this->apiSuccess([
            'prefixes' => \ObsidianSlicers\TroopTracker\Service\ThreadPrefixes::ensure($nodeIds),
        ]);
    }

    /**
     * POST trooper-style: a trooper picked a theme on Troop Tracker, so their forum account moves
     * to the Troop Tracker style built for it. 404 when no style is built for that theme.
     */
    public function actionPostTrooperStyle(ParameterBag $params): \XF\Mvc\Reply\AbstractReply
    {
        $userId = $this->filter('user_id', 'uint');
        $theme = $this->filter('theme', 'str');

        /** @var \XF\Entity\User|null $user */
        $user = $userId ? $this->em()->find('XF:User', $userId) : null;

        if (!$user || $theme === '') {
            return $this->apiError('user_id and theme are required.', 'user_and_theme_required', [], 400);
        }

        if (!\ObsidianSlicers\TroopTracker\Service\StyleSync::applyTrackerTheme($user, $theme)) {
            return $this->apiError('No Troop Tracker style is built for that theme.', 'style_not_built', [], 404);
        }

        return $this->apiSuccess(['style_id' => $user->style_id]);
    }

    public function actionBlockUser(ParameterBag $params): ApiResultReply
    {
        $visitor       = \XF::visitor();
        $blockerUserId = $visitor->user_id;
        $blockedUserId = $this->filter('blocked_id', 'uint');

        if (!$blockedUserId) {
            return $this->apiResult(['error' => 'blocked_id is required.']);
        }

        if ($blockerUserId === $blockedUserId) {
            return $this->apiResult(['error' => 'You cannot block yourself.']);
        }

        $blocked = $this->em()->find('XF:User', $blockedUserId);
        if (!$blocked) {
            return $this->apiResult(['error' => 'User not found.']);
        }

        try {
            $ignoredEntity = $this->em()->findOne('XF:UserIgnored', [
                'user_id'         => $blockerUserId,
                'ignored_user_id' => $blockedUserId,
            ]);

            if ($ignoredEntity) {
                $ignoredEntity->delete();
                return $this->apiResult(['message' => 'User unblocked successfully.', 'blocked' => false]);
            }

            $ignoredEntity                  = $this->em()->create('XF:UserIgnored');
            $ignoredEntity->user_id         = $blockerUserId;
            $ignoredEntity->ignored_user_id = $blockedUserId;
            $ignoredEntity->save();

            return $this->apiResult(['message' => 'User blocked successfully.', 'blocked' => true]);
        } catch (\Exception $e) {
            \XF::logException($e);
            return $this->apiResult(['error' => 'Failed to block user.']);
        }
    }

    public function actionGetBlockUser(ParameterBag $params): ApiResultReply
    {
        return $this->actionBlockUser($params);
    }

    public function actionReportPost(ParameterBag $params): ApiResultReply
    {
        $postId  = $this->filter('post_id', 'uint');
        $message = $this->filter('message', 'str') ?: 'No reason provided.';

        if (!$postId) {
            return $this->apiResult(['error' => 'post_id is required.']);
        }

        $post = $this->em()->find('XF:Post', $postId);
        if (!$post) {
            return $this->apiResult(['error' => 'Post not found.']);
        }

        try {
            /** @var \XF\Service\Report\Creator $creator */
            $creator = $this->service('XF:Report\Creator', 'post', $post);
            $creator->setMessage($message);

            if (!$creator->validate($errors)) {
                return $this->apiResult(['error' => 'Validation failed.', 'details' => $errors]);
            }

            $report = $creator->save();

            if ($report) {
                if ($report->report_state !== 'open') {
                    $report->report_state = 'open';
                    $report->save();
                }

                return $this->apiResult([
                    'message'      => 'Post reported successfully.',
                    'report_id'    => $report->report_id,
                    'report_state' => $report->report_state,
                ]);
            }

            return $this->apiResult(['error' => 'Failed to report post.']);
        } catch (\Exception $e) {
            \XF::logException($e);
            return $this->apiResult(['error' => 'Failed to report post.']);
        }
    }

    public function actionGetReportPost(ParameterBag $params): ApiResultReply
    {
        return $this->actionReportPost($params);
    }

    /**
     * GET /api/trooper-api/version
     */
    public function actionGetVersion(ParameterBag $params): ApiResultReply
    {
        /** @var \XF\Entity\AddOn|null $addOn */
        $addOn = $this->em()->find('XF:AddOn', 'ObsidianSlicers/TroopTracker');

        return $this->apiResult([
            'version' => $addOn ? $addOn->version_string : null,
            'version_id' => $addOn ? $addOn->version_id : null,
            // the tracker leaves the roster out of event threads when the forum can show it live
            'event_box' => \ObsidianSlicers\TroopTracker\Service\TrackerApi::isConfigured(),
            // 1.3.1: the forum makes the event thread prefixes (POST thread-prefixes)
            'thread_prefixes' => true,
        ]);
    }

    public function actionPostWatchThread(ParameterBag $params): ApiResultReply
    {
        $this->assertApiScope('thread:write');

        $threadId       = $this->filter('thread_id', 'uint');
        $emailSubscribe = $this->filter('email_subscribe', 'bool');

        if (!$threadId) {
            return $this->apiResult(['error' => 'thread_id is required.']);
        }

        $thread = $this->em()->find('XF:Thread', $threadId);
        if (!$thread) {
            return $this->apiResult(['error' => 'Thread not found.']);
        }

        $state = $emailSubscribe ? 'watch_email' : 'watch_no_email';

        /** @var \XF\Repository\ThreadWatchRepository $repo */
        $repo = $this->repository('XF:ThreadWatch');
        $repo->setWatchState($thread, \XF::visitor(), $state);

        return $this->apiResult(['success' => true, 'watching' => true, 'email_subscribe' => $emailSubscribe]);
    }

    public function actionDeleteWatchThread(ParameterBag $params): ApiResultReply
    {
        $this->assertApiScope('thread:write');

        $threadId = $this->filter('thread_id', 'uint');

        if (!$threadId) {
            return $this->apiResult(['error' => 'thread_id is required.']);
        }

        $thread = $this->em()->find('XF:Thread', $threadId);
        if (!$thread) {
            return $this->apiResult(['error' => 'Thread not found.']);
        }

        /** @var \XF\Repository\ThreadWatchRepository $repo */
        $repo = $this->repository('XF:ThreadWatch');
        $repo->setWatchState($thread, \XF::visitor(), 'delete');

        return $this->apiResult(['success' => true, 'watching' => false]);
    }
}
