@php
    use App\Enums\ListStage;
    $steps = [ListStage::WithOffice, ListStage::SupervisorReview, ListStage::OperationsReview, ListStage::Approved];
    $isBack = in_array($stage, [ListStage::Returned, ListStage::ReturnedToSupervisor], true);
    $at = match ($stage) { ListStage::Returned => 0, ListStage::ReturnedToSupervisor => 1, default => array_search($stage, $steps, true) };
@endphp
<ol class="steps">
    @foreach ($steps as $index => $step)<li @class(['done' => $index < $at || $stage === ListStage::Approved, 'now' => $index === $at && ! $isBack && $stage !== ListStage::Approved, 'back' => $index === $at && $isBack]) @if ($index === $at) aria-current="step" @endif>{{ $index === $at ? $stage->label() : $step->label() }}</li>@endforeach
</ol>
