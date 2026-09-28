<?php

namespace App\Http\Controllers;

use App\AI\BusinessContextBuilder;
use App\AI\BusinessCopilot;
use App\AI\BusinessIntent;
use App\Demo\DemoClock;
use App\Models\AiBrief;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AiController extends Controller
{
    public function index(Request $request, BusinessIntent $intents, BusinessContextBuilder $builder, BusinessCopilot $copilot)
    {
        $input = $request->validate(['question' => ['nullable', 'string', 'max:500'], 'topic' => ['nullable', Rule::in(array_keys(BusinessIntent::QUESTIONS))], 'daily' => ['nullable', 'boolean']]);
        $company = $request->user()->company;
        $question = $input['question'] ?? '';
        $intent = $question !== '' ? $intents->detect($question) : ($input['topic'] ?? 'profit');
        $daily = $request->boolean('daily');
        // A question is classified locally and discarded after rendering; providers never receive raw user input.
        $context = $builder->build($company, $intent ?? 'profit', $daily);
        $answer = $copilot->answer($company, $context, $request->isMethod('post') && $intent !== null);
        if ($daily && $request->isMethod('get') && ! $company->is_demo) {
            $brief = AiBrief::where('brief_date', DemoClock::now($company)->subDay()->toDateString())->first();
            if ($brief) {
                $context = $brief->context;
                $answer = $brief->answer;
            }
        }

        return response()->view('ai.index', compact('context', 'answer', 'company', 'question', 'intent', 'daily') + ['questions' => BusinessIntent::QUESTIONS, 'ready' => $copilot->configured($company->ai_provider) && $company->ai_enabled && ! $company->is_demo])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'same-origin');
    }

    public function settings(Request $request, BusinessCopilot $copilot)
    {
        return view('ai.settings', ['company' => $request->user()->company, 'providers' => ['openai' => $copilot->configured('openai'), 'nvidia' => $copilot->configured('nvidia')]]);
    }

    public function save(Request $request, AuditService $audit)
    {
        $data = $request->validate(['ai_provider' => ['nullable', Rule::in(['openai', 'nvidia'])], 'ai_enabled' => ['required', 'boolean'], 'ai_daily_brief' => ['required', 'boolean']]);
        if ($request->boolean('ai_enabled') && (! ($data['ai_provider'] ?? null) || ! app(BusinessCopilot::class)->configured($data['ai_provider']))) {
            return back()->withErrors(['ai_provider' => 'Сначала задайте ключ и модель выбранного провайдера в .env на сервере.'])->withInput();
        }
        $company = $request->user()->company;
        $before = $company->only(array_keys($data));
        DB::transaction(function () use ($company, $data, $audit, $before) {
            $company->forceFill($data)->save();
            $audit->record('ai.settings.updated', $company, $before, $data);
        });

        return redirect()->route('ai.settings')->with('status', 'Настройки помощника сохранены.');
    }
}
