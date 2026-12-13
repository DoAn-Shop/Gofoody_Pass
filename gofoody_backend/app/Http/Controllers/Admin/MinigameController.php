<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MinigameGame as GameSlug;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Minigame\AttemptIndexRequest;
use App\Http\Requests\Admin\Minigame\SaveBudgetRequest;
use App\Http\Requests\Admin\Minigame\SavePrizeRequest;
use App\Http\Requests\Admin\Minigame\SaveQuestionRequest;
use App\Models\MinigameAuditLog;
use App\Models\MinigameBudget;
use App\Models\MinigameGame;
use App\Models\MinigamePrize;
use App\Models\MinigameQuizQuestion;
use App\Services\Minigame\AdminMinigameService;
use App\Services\Minigame\IngredientQuizService;
use App\Services\Minigame\MinigameService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

// Trung tâm Minigame trên web quản trị, chỉ Admin (route role:admin, kể cả GET). Staff bị chặn.
class MinigameController extends Controller
{
    public function __construct(
        private readonly AdminMinigameService $admin,
        private readonly MinigameService $minigame,
        private readonly IngredientQuizService $quiz,
    ) {}

    public function index(): View
    {
        $this->quiz->expireDue(); // dự phòng cron: số giữ chỗ hiển thị luôn đúng
        $games = MinigameGame::with(['prizes' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])->orderBy('id')->get();
        $periods = AdminMinigameService::editablePeriods();

        return view('admin.minigame.index', [
            'enabled' => $this->minigame->globalEnabled(),
            'games' => $games,
            'configErrors' => $games->mapWithKeys(fn (MinigameGame $g) => [$g->id => $this->admin->configError($g)]),
            'periods' => $periods,
            'budgets' => MinigameBudget::whereIn('period', $periods)->get()->keyBy(fn ($b) => $b->period.'|'.$b->scope),
            'activeQuestions' => MinigameQuizQuestion::where('is_active', true)->count(),
            'logs' => MinigameAuditLog::with('actor:id,name')->orderByDesc('id')->limit(20)->get(),
        ]);
    }

    public function center(Request $request): RedirectResponse
    {
        $on = (bool) $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        $this->admin->setGlobal($on, $request->user());

        return back()->with('status', __($on ? 'api.minigame.center_on' : 'api.minigame.center_off'));
    }

    public function updateGame(Request $request, string $game): RedirectResponse
    {
        $model = $this->game($game);
        $data = $request->validate([
            'is_enabled' => ['sometimes', 'boolean'],
            'win_threshold' => [$game === GameSlug::IngredientQuiz->value ? 'sometimes' : 'prohibited', 'integer', 'between:1,'.IngredientQuizService::QUESTION_COUNT],
        ]);
        if (array_key_exists('win_threshold', $data)) {
            $this->admin->setThreshold($model, (int) $data['win_threshold'], $request->user());
        }
        if (array_key_exists('is_enabled', $data)) {
            $this->admin->setGameEnabled($model, (bool) $data['is_enabled'], $request->user());
        }

        return back()->with('status', __('api.minigame.saved'));
    }

    public function saveBudget(SaveBudgetRequest $request): RedirectResponse
    {
        $d = $request->validated();
        $this->admin->saveBudget($d['scope'], $d['period'], (int) $d['cap_amount'], $request->user());

        return back()->with('status', __('api.minigame.saved'));
    }

    public function createPrize(string $game): View
    {
        return view('admin.minigame.prize-form', ['game' => $this->game($game), 'prize' => new MinigamePrize(['is_active' => true, 'valid_days' => 7])]);
    }

    public function editPrize(string $game, int $prize): View
    {
        $model = $this->game($game);

        return view('admin.minigame.prize-form', ['game' => $model, 'prize' => MinigamePrize::where('game_id', $model->id)->findOrFail($prize)]);
    }

    public function storePrize(SavePrizeRequest $request, string $game): RedirectResponse
    {
        $this->admin->savePrize($this->game($game), null, $request->prize(), $request->user());

        return redirect()->route('admin.minigame.index')->with('status', __('api.minigame.saved'));
    }

    public function updatePrize(SavePrizeRequest $request, string $game, int $prize): RedirectResponse
    {
        $this->admin->savePrize($this->game($game), $prize, $request->prize(), $request->user());

        return redirect()->route('admin.minigame.index')->with('status', __('api.minigame.saved'));
    }

    public function destroyPrize(Request $request, string $game, int $prize): RedirectResponse
    {
        $this->admin->deletePrize($this->game($game), $prize, $request->user());

        return back()->with('status', __('api.minigame.prize_deleted'));
    }

    public function questions(): View
    {
        return view('admin.minigame.questions', ['questions' => MinigameQuizQuestion::orderByDesc('id')->paginate(20)]);
    }

    public function createQuestion(): View
    {
        return view('admin.minigame.question-form', ['question' => new MinigameQuizQuestion(['is_active' => true, 'options' => ['', '', '', ''], 'correct_index' => 0])]);
    }

    public function editQuestion(int $question): View
    {
        return view('admin.minigame.question-form', ['question' => MinigameQuizQuestion::findOrFail($question)]);
    }

    public function storeQuestion(SaveQuestionRequest $request): RedirectResponse
    {
        $this->admin->saveQuestion(null, $request->validated(), $request->user());

        return redirect()->route('admin.minigame.questions')->with('status', __('api.minigame.question_saved'));
    }

    public function updateQuestion(SaveQuestionRequest $request, int $question): RedirectResponse
    {
        $this->admin->saveQuestion($question, $request->validated(), $request->user());

        return redirect()->route('admin.minigame.questions')->with('status', __('api.minigame.question_saved'));
    }

    public function destroyQuestion(Request $request, int $question): RedirectResponse
    {
        $this->admin->deleteQuestion($question, $request->user());

        return back()->with('status', __('api.minigame.question_deleted'));
    }

    public function attempts(AttemptIndexRequest $request): View
    {
        $this->quiz->expireDue();

        return view('admin.minigame.attempts', ['attempts' => $this->admin->attempts($request->validated()), 'filters' => $request->validated()]);
    }

    private function game(string $slug): MinigameGame
    {
        return MinigameGame::where('slug', $slug)->firstOrFail();
    }
}
