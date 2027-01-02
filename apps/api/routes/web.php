<?php

use App\Http\Controllers\AccountController as Account;
use App\Http\Controllers\AssetAccessController as AssetAccess;
use App\Http\Controllers\AssetController as AssetCtrl;
use App\Http\Controllers\AssetFolderController as AssetFolder;
use App\Http\Controllers\AssetUploadController as AssetUpload;
use App\Http\Controllers\BreakdownController as Breakdown;
use App\Http\Controllers\BudgetController as Budget;
use App\Http\Controllers\CallSheetController as CallSheet;
use App\Http\Controllers\CrewAssignmentController as CrewAssignment;
use App\Http\Controllers\CrewAvailabilityController as CrewAvailability;
use App\Http\Controllers\CrewController as Crew;
use App\Http\Controllers\CrewPositionController as CrewPosition;
use App\Http\Controllers\CrewRateContractController as CrewRateContract;
use App\Http\Controllers\DeliverableController as Deliverable;
use App\Http\Controllers\DepartmentController as Department;
use App\Http\Controllers\ExpenseController as Expense;
use App\Http\Controllers\InvitationController as Invite;
use App\Http\Controllers\MemberController as Team;
use App\Http\Controllers\PettyCashController as PettyCash;
use App\Http\Controllers\PostProductionController as PostProduction;
use App\Http\Controllers\PostProductionReviewController as PostProductionReview;
use App\Http\Controllers\ProcessingController as Processing;
use App\Http\Controllers\ProductionCalendarController as ProductionCalendar;
use App\Http\Controllers\ProductionPhaseController as Phase;
use App\Http\Controllers\ProjectActivityController as ProjectActivity;
use App\Http\Controllers\ProjectController as Project;
use App\Http\Controllers\ProjectMemberController as ProjectTeam;
use App\Http\Controllers\ProjectMilestoneController as Milestone;
use App\Http\Controllers\ProjectSettingsController as ProjectSettings;
use App\Http\Controllers\ProjectTagController as ProjectTag;
use App\Http\Controllers\SceneController as Scene;
use App\Http\Controllers\ScheduleController as Schedule;
use App\Http\Controllers\ScreenplayController as Screenplay;
use App\Http\Controllers\ShootingController as Shooting;
use App\Http\Controllers\ShootingExecutionController as ShootingExec;
use App\Http\Controllers\ShotController as Shot;
use App\Http\Controllers\TaskController as Task;
use App\Http\Controllers\TaskDetailsController as TaskDetails;
use App\Http\Controllers\TaskWorkflowController as TaskWorkflow;
use App\Http\Controllers\WorkingCalendarController as WorkingCalendar;
use App\Http\Controllers\WorkspaceController as Studio;
use App\Http\Middleware\Eligible;
use App\Http\Middleware\ResolveWorkspace;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->group(function () {
    Route::middleware('throttle:identity')->group(function () {
        Route::post('auth/register', [Account::class, 'register']);
        Route::post('auth/login', [Account::class, 'login']);
        Route::post('auth/forgot-password', [Account::class, 'forgot']);
        Route::post('auth/reset-password', [Account::class, 'reset']);
    });
    Route::middleware(['auth:sanctum', Eligible::class])->group(function () {
        Route::post('auth/logout', [Account::class, 'logout']);
        Route::get('auth/me', [Account::class, 'me']);
        Route::post('auth/email/resend', [Account::class, 'resend'])->middleware('throttle:mail');
        Route::get('auth/email/verify/{id}/{hash}', [Account::class, 'verify'])->name('verification.verify')->middleware('signed');
        Route::post('auth/confirm-password', [Account::class, 'confirm'])->middleware('throttle:identity');
        Route::middleware('verified')->group(function () {
            Route::get('profile', [Account::class, 'me']);
            Route::patch('profile', [Account::class, 'update']);
            Route::put('profile/password', [Account::class, 'change'])->middleware('throttle:identity');
            Route::get('workspaces', [Studio::class, 'index']);
            Route::post('workspaces', [Studio::class, 'create'])->middleware('throttle:10,1');
            Route::post('invitations/accept', [Invite::class, 'accept'])->middleware('throttle:10,1');
            Route::prefix('workspaces/{workspace}')->middleware(ResolveWorkspace::class)->group(function () {
                Route::get('/', [Studio::class, 'show']);
                Route::patch('/', [Studio::class, 'update']);
                Route::post('switch', [Studio::class, 'select']);
                Route::post('leave', [Team::class, 'leave']);
                Route::post('transfer-ownership', [Team::class, 'transfer']);
                Route::get('members', [Team::class, 'index']);
                Route::get('members/{member}', [Team::class, 'show']);
                Route::patch('members/{member}', [Team::class, 'update']);
                Route::delete('members/{member}', [Team::class, 'remove']);
                Route::get('roles', [Team::class, 'roles']);
                Route::get('permissions', [Team::class, 'permissions']);
                Route::put('members/{member}/roles', [Team::class, 'assign']);
                Route::get('invitations', [Invite::class, 'index']);
                Route::post('invitations', [Invite::class, 'create'])->middleware('throttle:mail');
                Route::post('invitations/{invitation}/resend', [Invite::class, 'resend'])->middleware('throttle:mail');
                Route::delete('invitations/{invitation}', [Invite::class, 'revoke']);

                // Phase 5 — Film Project Management
                Route::get('project-tags', [ProjectTag::class, 'index']);
                Route::post('project-tags', [ProjectTag::class, 'store']);
                Route::patch('project-tags/{tag}', [ProjectTag::class, 'update']);
                Route::delete('project-tags/{tag}', [ProjectTag::class, 'destroy']);

                Route::get('projects', [Project::class, 'index']);
                Route::get('projects/summary', [Project::class, 'summary']);
                Route::post('projects', [Project::class, 'store']);
                Route::get('projects/{project}', [Project::class, 'show']);
                Route::patch('projects/{project}', [Project::class, 'update']);
                Route::post('projects/{project}/transition', [Project::class, 'transition']);
                Route::post('projects/{project}/archive', [Project::class, 'archive']);
                Route::post('projects/{project}/restore', [Project::class, 'restore']);

                Route::get('projects/{project}/settings', [ProjectSettings::class, 'show']);
                Route::patch('projects/{project}/settings', [ProjectSettings::class, 'update']);

                Route::get('projects/{project}/members', [ProjectTeam::class, 'index']);
                Route::get('projects/{project}/members/candidates', [ProjectTeam::class, 'candidates']);
                Route::post('projects/{project}/members', [ProjectTeam::class, 'store']);
                Route::patch('projects/{project}/members/{member}', [ProjectTeam::class, 'update']);
                Route::delete('projects/{project}/members/{member}', [ProjectTeam::class, 'destroy']);

                Route::get('projects/{project}/phases', [Phase::class, 'index']);
                Route::post('projects/{project}/phases', [Phase::class, 'store']);
                Route::put('projects/{project}/phases/reorder', [Phase::class, 'reorder']);
                Route::patch('projects/{project}/phases/{phase}', [Phase::class, 'update']);
                Route::delete('projects/{project}/phases/{phase}', [Phase::class, 'destroy']);

                Route::get('projects/{project}/milestones', [Milestone::class, 'index']);
                Route::post('projects/{project}/milestones', [Milestone::class, 'store']);
                Route::get('projects/{project}/milestones/{milestone}', [Milestone::class, 'show']);
                Route::patch('projects/{project}/milestones/{milestone}', [Milestone::class, 'update']);
                Route::delete('projects/{project}/milestones/{milestone}', [Milestone::class, 'destroy']);

                Route::put('projects/{project}/tags', [ProjectTag::class, 'syncProjectTags']);
                Route::get('projects/{project}/status-history', [ProjectActivity::class, 'history']);
                Route::get('projects/{project}/activity', [ProjectActivity::class, 'activity']);

                // Phase 6: Crew & Department Management
                Route::get('crew', [Crew::class, 'index']);
                Route::get('crew/summary', [Crew::class, 'summary']);
                Route::get('crew/candidates', [Crew::class, 'candidates']);
                Route::post('crew', [Crew::class, 'store']);
                Route::get('crew/{crew}', [Crew::class, 'show']);
                Route::patch('crew/{crew}', [Crew::class, 'update']);
                Route::post('crew/{crew}/archive', [Crew::class, 'archive']);
                Route::post('crew/{crew}/restore', [Crew::class, 'restore']);

                Route::get('crew/{crew}/availability', [CrewAvailability::class, 'index']);
                Route::post('crew/{crew}/availability', [CrewAvailability::class, 'store']);
                Route::patch('crew/{crew}/availability/{availability}', [CrewAvailability::class, 'update']);
                Route::delete('crew/{crew}/availability/{availability}', [CrewAvailability::class, 'destroy']);
                Route::get('crew/{crew}/assignment-conflicts', [CrewAvailability::class, 'conflicts']);

                Route::get('crew/{crew}/rates', [CrewRateContract::class, 'rates']);
                Route::post('crew/{crew}/rates', [CrewRateContract::class, 'storeRate']);
                Route::patch('crew/{crew}/rates/{rate}', [CrewRateContract::class, 'updateRate']);

                Route::get('departments', [Department::class, 'index']);
                Route::post('departments', [Department::class, 'store']);
                Route::patch('departments/{department}', [Department::class, 'update']);
                Route::post('departments/{department}/archive', [Department::class, 'archive']);
                Route::post('departments/{department}/restore', [Department::class, 'restore']);

                Route::get('crew-positions', [CrewPosition::class, 'index']);
                Route::post('crew-positions', [CrewPosition::class, 'store']);
                Route::patch('crew-positions/{position}', [CrewPosition::class, 'update']);
                Route::post('crew-positions/{position}/archive', [CrewPosition::class, 'archive']);
                Route::post('crew-positions/{position}/restore', [CrewPosition::class, 'restore']);

                Route::get('projects/{project}/crew', [CrewAssignment::class, 'index']);
                Route::post('projects/{project}/crew', [CrewAssignment::class, 'store']);
                Route::get('projects/{project}/crew/{assignment}', [CrewAssignment::class, 'show']);
                Route::patch('projects/{project}/crew/{assignment}', [CrewAssignment::class, 'update']);
                Route::post('projects/{project}/crew/{assignment}/transition', [CrewAssignment::class, 'transition']);
                Route::post('projects/{project}/crew/{assignment}/cancel', [CrewAssignment::class, 'cancel']);

                Route::get('projects/{project}/crew/{assignment}/contracts', [CrewRateContract::class, 'contracts']);
                Route::post('projects/{project}/crew/{assignment}/contracts', [CrewRateContract::class, 'storeContract']);
                Route::patch('projects/{project}/crew/{assignment}/contracts/{contract}', [CrewRateContract::class, 'updateContract']);

                // Phase 7: Task Management & Kanban Board
                Route::get('my-tasks', [Task::class, 'myTasks']);

                Route::get('projects/{project}/task-workflow', [TaskWorkflow::class, 'show']);
                Route::post('projects/{project}/task-workflow/statuses', [TaskWorkflow::class, 'storeStatus']);
                Route::put('projects/{project}/task-workflow/statuses/reorder', [TaskWorkflow::class, 'reorder']);
                Route::patch('projects/{project}/task-workflow/statuses/{status}', [TaskWorkflow::class, 'updateStatus']);
                Route::post('projects/{project}/task-workflow/statuses/{status}/archive', [TaskWorkflow::class, 'archiveStatus']);

                Route::get('projects/{project}/task-labels', [TaskDetails::class, 'labels']);
                Route::post('projects/{project}/task-labels', [TaskDetails::class, 'storeLabel']);

                Route::get('projects/{project}/task-board', [Task::class, 'board']);
                Route::get('projects/{project}/tasks/summary', [Task::class, 'summary']);
                Route::get('projects/{project}/tasks', [Task::class, 'index']);
                Route::post('projects/{project}/tasks', [Task::class, 'store']);
                Route::get('projects/{project}/tasks/{task}', [Task::class, 'show']);
                Route::patch('projects/{project}/tasks/{task}', [Task::class, 'update']);
                Route::post('projects/{project}/tasks/{task}/move', [Task::class, 'move']);
                Route::post('projects/{project}/tasks/{task}/archive', [Task::class, 'archive']);
                Route::post('projects/{project}/tasks/{task}/restore', [Task::class, 'restore']);

                Route::post('projects/{project}/tasks/{task}/assignees', [TaskDetails::class, 'addAssignee']);
                Route::delete('projects/{project}/tasks/{task}/assignees/{assignee}', [TaskDetails::class, 'removeAssignee']);

                Route::post('projects/{project}/tasks/{task}/checklist', [TaskDetails::class, 'storeChecklist']);
                Route::patch('projects/{project}/tasks/{task}/checklist/{item}', [TaskDetails::class, 'updateChecklist']);
                Route::delete('projects/{project}/tasks/{task}/checklist/{item}', [TaskDetails::class, 'deleteChecklist']);

                Route::post('projects/{project}/tasks/{task}/dependencies', [TaskDetails::class, 'addDependency']);
                Route::delete('projects/{project}/tasks/{task}/dependencies/{dependency}', [TaskDetails::class, 'removeDependency']);

                Route::post('projects/{project}/tasks/{task}/comments', [TaskDetails::class, 'storeComment']);
                Route::patch('projects/{project}/tasks/{task}/comments/{comment}', [TaskDetails::class, 'updateComment']);
                Route::delete('projects/{project}/tasks/{task}/comments/{comment}', [TaskDetails::class, 'deleteComment']);

                // Phase 8: Production Timeline, Gantt Chart, Calendar & Scheduling Engine
                Route::get('working-calendars', [WorkingCalendar::class, 'index']);
                Route::post('working-calendars', [WorkingCalendar::class, 'store']);
                Route::get('working-calendars/{calendar}', [WorkingCalendar::class, 'show']);
                Route::patch('working-calendars/{calendar}', [WorkingCalendar::class, 'update']);
                Route::post('working-calendars/{calendar}/archive', [WorkingCalendar::class, 'archive']);
                Route::post('working-calendars/{calendar}/exceptions', [WorkingCalendar::class, 'storeException']);
                Route::delete('working-calendars/{calendar}/exceptions/{exception}', [WorkingCalendar::class, 'deleteException']);

                Route::get('calendar', [ProductionCalendar::class, 'index']);
                Route::post('calendar-events', [ProductionCalendar::class, 'store']);
                Route::patch('calendar-events/{event}', [ProductionCalendar::class, 'update']);
                Route::post('calendar-events/{event}/archive', [ProductionCalendar::class, 'archive']);

                Route::get('projects/{project}/timeline', [Schedule::class, 'timeline']);
                Route::get('projects/{project}/schedule/settings', [Schedule::class, 'settings']);
                Route::patch('projects/{project}/schedule/settings', [Schedule::class, 'updateSettings']);
                Route::get('projects/{project}/schedule/critical-path', [Schedule::class, 'criticalPath']);
                Route::get('projects/{project}/schedule/conflicts', [Schedule::class, 'conflicts']);
                Route::post('projects/{project}/schedule/preview', [Schedule::class, 'preview']);
                Route::post('projects/{project}/schedule/apply', [Schedule::class, 'apply']);
                Route::get('projects/{project}/schedule/baselines', [Schedule::class, 'baselines']);
                Route::post('projects/{project}/schedule/baselines', [Schedule::class, 'storeBaseline']);
                Route::get('projects/{project}/schedule/baselines/{baseline}', [Schedule::class, 'showBaseline']);
                Route::post('projects/{project}/schedule/baselines/{baseline}/archive', [Schedule::class, 'archiveBaseline']);
                Route::get('projects/{project}/schedule/variance', [Schedule::class, 'variance']);

                // Phase 9: Screenplay Management, Script Breakdown, Scenes & Shot List
                Route::get('projects/{project}/screenplays', [Screenplay::class, 'index']);
                Route::post('projects/{project}/screenplays', [Screenplay::class, 'store']);
                Route::get('projects/{project}/screenplays/{screenplay}', [Screenplay::class, 'show']);
                Route::patch('projects/{project}/screenplays/{screenplay}', [Screenplay::class, 'update']);
                Route::post('projects/{project}/screenplays/{screenplay}/archive', [Screenplay::class, 'archive']);
                Route::get('projects/{project}/screenplays/{screenplay}/revisions', [Screenplay::class, 'revisions']);
                Route::post('projects/{project}/screenplays/{screenplay}/revisions', [Screenplay::class, 'storeRevision']);
                Route::get('projects/{project}/screenplays/{screenplay}/revisions/{revision}', [Screenplay::class, 'showRevision']);
                Route::post('projects/{project}/screenplays/{screenplay}/import/preview', [Screenplay::class, 'importPreview']);
                Route::post('projects/{project}/screenplays/{screenplay}/import/apply', [Screenplay::class, 'importApply']);

                Route::get('projects/{project}/scenes', [Scene::class, 'index']);
                Route::post('projects/{project}/scenes', [Scene::class, 'store']);
                Route::put('projects/{project}/scenes/reorder', [Scene::class, 'reorder']);
                Route::get('projects/{project}/scenes/{scene}', [Scene::class, 'show']);
                Route::patch('projects/{project}/scenes/{scene}', [Scene::class, 'update']);
                Route::post('projects/{project}/scenes/{scene}/archive', [Scene::class, 'archive']);
                Route::post('projects/{project}/scenes/{scene}/characters/{character}', [Scene::class, 'attachCharacter']);
                Route::delete('projects/{project}/scenes/{scene}/characters/{character}', [Scene::class, 'detachCharacter']);
                Route::post('projects/{project}/scenes/{scene}/tasks/{task}', [Scene::class, 'linkTask']);
                Route::delete('projects/{project}/scenes/{scene}/tasks/{task}', [Scene::class, 'unlinkTask']);

                Route::get('projects/{project}/characters', [Scene::class, 'characters']);
                Route::post('projects/{project}/characters', [Scene::class, 'storeCharacter']);
                Route::patch('projects/{project}/characters/{character}', [Scene::class, 'updateCharacter']);

                Route::get('projects/{project}/locations', [Scene::class, 'locations']);
                Route::post('projects/{project}/locations', [Scene::class, 'storeLocation']);
                Route::patch('projects/{project}/locations/{location}', [Scene::class, 'updateLocation']);

                Route::get('projects/{project}/breakdown-categories', [Breakdown::class, 'categories']);
                Route::post('projects/{project}/breakdown-categories', [Breakdown::class, 'storeCategory']);
                Route::get('projects/{project}/breakdown-elements', [Breakdown::class, 'elements']);
                Route::post('projects/{project}/breakdown-elements', [Breakdown::class, 'storeElement']);
                Route::patch('projects/{project}/breakdown-elements/{element}', [Breakdown::class, 'updateElement']);
                Route::get('projects/{project}/scenes/{scene}/breakdown', [Breakdown::class, 'sceneBreakdown']);
                Route::post('projects/{project}/scenes/{scene}/breakdown', [Breakdown::class, 'attachToScene']);
                Route::delete('projects/{project}/scenes/{scene}/breakdown/{association}', [Breakdown::class, 'detachFromScene']);
                Route::post('projects/{project}/scenes/{scene}/annotations', [Breakdown::class, 'storeAnnotation']);
                Route::delete('projects/{project}/scenes/{scene}/annotations/{annotation}', [Breakdown::class, 'deleteAnnotation']);
                Route::get('projects/{project}/breakdown-reports', [Breakdown::class, 'reports']);

                Route::get('projects/{project}/shots', [Shot::class, 'index']);
                Route::get('projects/{project}/shot-reports', [Shot::class, 'reports']);
                Route::get('projects/{project}/scenes/{scene}/shots', [Shot::class, 'sceneShots']);
                Route::post('projects/{project}/scenes/{scene}/shots', [Shot::class, 'store']);
                Route::put('projects/{project}/scenes/{scene}/shots/reorder', [Shot::class, 'reorder']);
                Route::patch('projects/{project}/scenes/{scene}/shots/{shot}', [Shot::class, 'update']);
                Route::post('projects/{project}/scenes/{scene}/shots/{shot}/transition', [Shot::class, 'transition']);
                Route::post('projects/{project}/scenes/{scene}/shots/{shot}/archive', [Shot::class, 'archive']);
                Route::post('projects/{project}/scenes/{scene}/shots/{shot}/tasks/{task}', [Shot::class, 'linkTask']);

                // Phase 10: Shooting Management, Call Sheets, Take Logging & DPR
                Route::get('projects/{project}/shooting-progress', [ShootingExec::class, 'progress']);
                Route::get('projects/{project}/shooting-units', [Shooting::class, 'units']);
                Route::post('projects/{project}/shooting-units', [Shooting::class, 'storeUnit']);
                Route::get('projects/{project}/shooting-days', [Shooting::class, 'days']);
                Route::post('projects/{project}/shooting-days', [Shooting::class, 'storeDay']);
                Route::get('projects/{project}/shooting-days/{day}', [Shooting::class, 'showDay']);
                Route::post('projects/{project}/shooting-days/{day}/transition', [Shooting::class, 'transitionDay']);
                Route::post('projects/{project}/shooting-days/{day}/strips', [Shooting::class, 'storeStrip']);
                Route::put('projects/{project}/shooting-days/{day}/strips/reorder', [Shooting::class, 'reorderStrips']);
                Route::post('projects/{project}/shooting-days/{day}/call-assignments', [Shooting::class, 'storeCallAssignment']);
                Route::get('projects/{project}/shooting-days/{day}/conflicts', [Shooting::class, 'conflicts']);

                Route::get('projects/{project}/shooting-days/{day}/call-sheet', [CallSheet::class, 'showOrCreate']);
                Route::put('projects/{project}/shooting-days/{day}/call-sheet', [CallSheet::class, 'upsert']);
                Route::post('projects/{project}/shooting-days/{day}/call-sheet/publish', [CallSheet::class, 'publish']);
                Route::get('projects/{project}/shooting-days/{day}/call-sheet/revisions', [CallSheet::class, 'revisions']);

                Route::post('projects/{project}/shooting-days/{day}/executions', [ShootingExec::class, 'storeExecution']);
                Route::patch('projects/{project}/shot-executions/{execution}', [ShootingExec::class, 'updateExecution']);
                Route::post('projects/{project}/shot-executions/{execution}/takes', [ShootingExec::class, 'storeTake']);
                Route::post('projects/{project}/shot-executions/{execution}/takes/{take}/select', [ShootingExec::class, 'selectPreferredTake']);
                Route::post('projects/{project}/shooting-days/{day}/continuity-notes', [ShootingExec::class, 'storeContinuityNote']);
                Route::post('projects/{project}/shooting-days/{day}/issues', [ShootingExec::class, 'storeIssue']);
                Route::post('projects/{project}/shooting-days/{day}/reports/finalize', [ShootingExec::class, 'finalizeReport']);

                // Phase 11: Budgeting, Expense Management & Production Financial Control
                Route::get('projects/{project}/finance/overview', [Budget::class, 'overview']);
                Route::get('projects/{project}/finance/reports', [PettyCash::class, 'reports']);
                Route::get('projects/{project}/budget-categories', [Budget::class, 'categories']);
                Route::get('projects/{project}/budget-versions', [Budget::class, 'versions']);
                Route::post('projects/{project}/budget-versions', [Budget::class, 'storeVersion']);
                Route::get('projects/{project}/budget-versions/{version}', [Budget::class, 'showVersion']);
                Route::post('projects/{project}/budget-versions/{version}/amend', [Budget::class, 'amendVersion']);
                Route::post('projects/{project}/budget-versions/{version}/lines', [Budget::class, 'storeLine']);
                Route::post('projects/{project}/budget-versions/{version}/submit', [Budget::class, 'submitVersion']);
                Route::post('projects/{project}/budget-versions/{version}/approve', [Budget::class, 'approveVersion']);
                Route::post('projects/{project}/budget-versions/{version}/reject', [Budget::class, 'rejectVersion']);

                Route::get('projects/{project}/commitments', [Expense::class, 'commitments']);
                Route::post('projects/{project}/commitments', [Expense::class, 'storeCommitment']);
                Route::post('projects/{project}/commitments/{commitment}/release', [Expense::class, 'releaseCommitment']);

                Route::get('projects/{project}/expenses', [Expense::class, 'index']);
                Route::post('projects/{project}/expenses', [Expense::class, 'store']);
                Route::get('projects/{project}/expenses/{expense}', [Expense::class, 'show']);
                Route::post('projects/{project}/expenses/{expense}/submit', [Expense::class, 'submit']);
                Route::post('projects/{project}/expenses/{expense}/approve', [Expense::class, 'approve']);
                Route::post('projects/{project}/expenses/{expense}/reject', [Expense::class, 'reject']);
                Route::post('projects/{project}/expenses/{expense}/recognize', [Expense::class, 'recognize']);
                Route::post('projects/{project}/expenses/{expense}/reverse', [Expense::class, 'reverse']);

                Route::get('projects/{project}/petty-cash', [PettyCash::class, 'funds']);
                Route::post('projects/{project}/petty-cash', [PettyCash::class, 'storeFund']);
                Route::post('projects/{project}/petty-cash/{fund}/transactions', [PettyCash::class, 'recordTransaction']);
                Route::post('projects/{project}/petty-cash/{fund}/reconcile', [PettyCash::class, 'reconcile']);

                // Phase 12: Post-Production Management, Version Review, Approval & Deliverables
                Route::get('projects/{project}/postproduction/overview', [PostProduction::class, 'overview']);
                Route::get('projects/{project}/postproduction/stages', [PostProduction::class, 'stages']);
                Route::get('projects/{project}/postproduction/handoffs', [PostProduction::class, 'handoffs']);
                Route::post('projects/{project}/postproduction/handoffs', [PostProduction::class, 'storeHandoff']);
                Route::post('projects/{project}/postproduction/handoffs/{handoff}/transition', [PostProduction::class, 'transitionHandoff']);
                Route::get('projects/{project}/postproduction/work-items', [PostProduction::class, 'workItems']);
                Route::post('projects/{project}/postproduction/work-items', [PostProduction::class, 'storeWorkItem']);
                Route::get('projects/{project}/postproduction/work-items/{item}', [PostProduction::class, 'showWorkItem']);
                Route::post('projects/{project}/postproduction/work-items/{item}/transition', [PostProduction::class, 'transitionWorkItem']);
                Route::post('projects/{project}/postproduction/work-items/{item}/archive', [PostProduction::class, 'archiveWorkItem']);
                Route::post('projects/{project}/postproduction/work-items/{item}/versions', [PostProduction::class, 'submitVersion']);
                Route::post('projects/{project}/postproduction/work-items/{item}/versions/{version}/approve', [PostProductionReview::class, 'approveVersion']);

                Route::post('projects/{project}/postproduction/work-items/{item}/review-rounds', [PostProductionReview::class, 'openRound']);
                Route::post('projects/{project}/postproduction/review-rounds/{round}/decisions', [PostProductionReview::class, 'recordDecision']);
                Route::post('projects/{project}/postproduction/review-rounds/{round}/comments', [PostProductionReview::class, 'addComment']);
                Route::patch('projects/{project}/postproduction/comments/{comment}', [PostProductionReview::class, 'updateCommentStatus']);

                Route::get('projects/{project}/deliverables', [Deliverable::class, 'index']);
                Route::post('projects/{project}/deliverables', [Deliverable::class, 'store']);
                Route::patch('projects/{project}/deliverables/{deliverable}/checks/{check}', [Deliverable::class, 'updateQc']);
                Route::post('projects/{project}/deliverables/{deliverable}/deliver', [Deliverable::class, 'deliver']);
                Route::post('projects/{project}/deliverables/{deliverable}/deliveries/{delivery}/accept', [Deliverable::class, 'acceptDelivery']);

                // Phase 13: Digital Asset Management, Secure Object Storage & Media Library
                Route::get('storage/quota', [AssetAccess::class, 'quota']);
                Route::patch('storage/quota', [AssetAccess::class, 'updateQuota']);
                Route::get('storage/reconciliation', [AssetAccess::class, 'reconciliation']);

                Route::get('projects/{project}/asset-folders', [AssetFolder::class, 'index']);
                Route::post('projects/{project}/asset-folders', [AssetFolder::class, 'store']);
                Route::patch('projects/{project}/asset-folders/{folder}', [AssetFolder::class, 'update']);
                Route::post('projects/{project}/asset-folders/{folder}/archive', [AssetFolder::class, 'archive']);
                Route::post('projects/{project}/asset-folders/{folder}/restore', [AssetFolder::class, 'restore']);

                Route::get('projects/{project}/assets', [AssetCtrl::class, 'index']);
                Route::get('projects/{project}/assets/{asset}', [AssetCtrl::class, 'show']);
                Route::patch('projects/{project}/assets/{asset}', [AssetCtrl::class, 'update']);
                Route::put('projects/{project}/assets/{asset}/tags', [AssetCtrl::class, 'syncTags']);
                Route::get('projects/{project}/assets/{asset}/versions', [AssetCtrl::class, 'versions']);
                Route::post('projects/{project}/assets/{asset}/versions/{version}/promote', [AssetCtrl::class, 'promoteVersion']);
                Route::post('projects/{project}/assets/{asset}/links', [AssetCtrl::class, 'addLink']);
                Route::delete('projects/{project}/assets/{asset}/links/{link}', [AssetCtrl::class, 'removeLink']);
                Route::post('projects/{project}/assets/{asset}/lifecycle/{action}', [AssetCtrl::class, 'transitionLifecycle'])->whereIn('action', ['archive', 'trash', 'restore']);
                Route::post('projects/{project}/assets/{asset}/purge', [AssetCtrl::class, 'purge']);

                Route::get('projects/{project}/assets/{asset}/preview', [AssetAccess::class, 'preview']);
                Route::get('projects/{project}/assets/{asset}/download', [AssetAccess::class, 'download']);
                Route::get('projects/{project}/assets/{asset}/stream', [AssetAccess::class, 'stream']);

                Route::get('projects/{project}/asset-uploads', [AssetUpload::class, 'index']);
                Route::post('projects/{project}/asset-uploads', [AssetUpload::class, 'initiate']);
                Route::put('projects/{project}/asset-uploads/{session}/content', [AssetUpload::class, 'uploadDirect']);
                Route::post('projects/{project}/asset-uploads/{session}/parts/sign', [AssetUpload::class, 'signParts']);
                Route::get('projects/{project}/asset-uploads/{session}/status', [AssetUpload::class, 'multipartStatus']);
                Route::post('projects/{project}/asset-uploads/{session}/finalize', [AssetUpload::class, 'finalize']);
                Route::post('projects/{project}/asset-uploads/{session}/abort', [AssetUpload::class, 'abort']);

                // Phase 14 — Asynchronous Media Processing & Intelligence
                Route::get('processing/overview', [Processing::class, 'overview']);
                Route::get('projects/{project}/processing/jobs', [Processing::class, 'index']);
                Route::get('projects/{project}/processing/jobs/{processingRequest}', [Processing::class, 'show']);
                Route::post('projects/{project}/processing/jobs/{processingRequest}/cancel', [Processing::class, 'cancel']);
                Route::post('projects/{project}/processing/jobs/{processingRequest}/retry', [Processing::class, 'retry']);
                Route::post('projects/{project}/asset-versions/{version}/processing', [Processing::class, 'store']);
                Route::get('projects/{project}/asset-versions/{version}/media-metadata', [Processing::class, 'mediaMetadata']);
                Route::get('projects/{project}/asset-versions/{version}/artifacts', [Processing::class, 'artifacts']);
                Route::get('projects/{project}/derived-artifacts/{artifact}/stream', [Processing::class, 'streamArtifact']);
            });
        });
    });
});
