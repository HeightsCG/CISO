<div class="page tprev">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title"><?php echo htmlspecialchars((string) ($this->content['title'] ?? $this->module['title']), ENT_QUOTES, 'UTF-8'); ?></h1>
        </div>
        <div class="headline__actions">
            <a class="btn btn--primary btn--pill" href="/training/module/id/<?php echo (int) $this->module['id']; ?>"><i class="fa-regular fa-pen"></i> Open Module</a>
        </div>
    </header>

    <div class="tprev__body">
        <?php if (count($this->missing_fields) > 0) { ?>
        <div class="alert alert-warning" role="status">These merge fields are empty in Training settings, so learners would see a placeholder: <?php echo htmlspecialchars(implode(', ', $this->missing_labels), ENT_QUOTES, 'UTF-8'); ?>.</div>
        <?php } ?>

        <section class="panel">
            <div class="panel__head">
                <h2 class="panel__title">Details</h2>
                <span class="badge <?php echo $this->version_label === 'Draft' ? 'badge--inactive' : 'badge--active'; ?>">Preview of <?php echo htmlspecialchars($this->version_label, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
            <div class="panel__body">
                <dl class="datalist datalist--record">
                    <?php if (!empty($this->content['level'])) { ?>
                    <dt>Level</dt>
                    <dd><?php echo htmlspecialchars((string) $this->content['level'], ENT_QUOTES, 'UTF-8'); ?></dd>
                    <?php } ?>
                    <?php if (!empty($this->content['estimated_minutes'])) { ?>
                    <dt>Estimated Minutes</dt>
                    <dd><?php echo (int) $this->content['estimated_minutes']; ?></dd>
                    <?php } ?>
                    <?php if (!empty($this->content['goal'])) { ?>
                    <dt>Goal</dt>
                    <dd><?php echo htmlspecialchars((string) $this->content['goal'], ENT_QUOTES, 'UTF-8'); ?></dd>
                    <?php } ?>
                </dl>
            </div>
        </section>

        <?php foreach ($this->content['items'] as $position => $item) { ?>
        <section class="panel tprev__item">
            <div class="panel__head">
                <h2 class="panel__title"><?php echo (int) $position + 1; ?>. <?php echo htmlspecialchars((string) ($item['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></h2>
                <span class="badge badge--inactive"><?php echo !empty($item['required']) ? 'Required' : 'Optional'; ?></span>
            </div>
            <div class="panel__body tprev__content">
                <?php if (($item['type'] ?? '') === 'lesson') { ?>
                    <?php foreach ($item['blocks'] as $block) { ?>
                        <?php if ($block['kind'] === 'p') { ?>
                        <p><?php echo htmlspecialchars($block['text'], ENT_QUOTES, 'UTF-8'); ?></p>
                        <?php } else { ?>
                        <ul>
                            <?php foreach ($block['items'] as $bullet) { ?>
                            <li><?php echo htmlspecialchars($bullet, ENT_QUOTES, 'UTF-8'); ?></li>
                            <?php } ?>
                        </ul>
                        <?php } ?>
                    <?php } ?>
                <?php } elseif (($item['type'] ?? '') === 'signoff') { ?>
                    <blockquote class="tprev__policy"><?php echo htmlspecialchars((string) ($item['policy_text'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></blockquote>
                    <p class="tprev__meta"><i class="fa-regular fa-signature" aria-hidden="true"></i> The learner signs this statement with their name.</p>
                <?php } elseif (($item['type'] ?? '') === 'quiz') { ?>
                    <ol class="tprev__questions">
                        <?php foreach ((array) ($item['questions'] ?? array()) as $question) { ?>
                        <li>
                            <p class="tprev__prompt"><?php echo htmlspecialchars((string) ($question['prompt'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
                            <ul class="tprev__choices">
                                <?php foreach ((array) ($question['choices'] ?? array()) as $choice) { ?>
                                <li class="<?php echo !empty($choice['correct']) ? 'is-correct' : ''; ?>"><?php if (!empty($choice['correct'])) { ?><i class="fa-regular fa-circle-check" aria-hidden="true"></i><span class="visually-hidden">Correct answer: </span><?php } else { ?><i class="fa-regular fa-circle" aria-hidden="true"></i><?php } ?> <?php echo htmlspecialchars((string) ($choice['text'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></li>
                                <?php } ?>
                            </ul>
                            <p class="tprev__meta"><?php echo htmlspecialchars((string) ($question['explanation'] ?? ''), ENT_QUOTES, 'UTF-8'); ?><?php if (!empty($question['lesson'])) { ?> Taught in lesson <?php echo (int) $question['lesson']; ?>.<?php } ?></p>
                        </li>
                        <?php } ?>
                    </ol>
                <?php } else { ?>
                    <?php if (!empty($item['instructions'])) { ?>
                    <p class="tprev__prompt"><?php echo htmlspecialchars((string) $item['instructions'], ENT_QUOTES, 'UTF-8'); ?></p>
                    <?php } ?>
                    <?php if (($item['exercise_type'] ?? '') === 'checklist') { ?>
                    <ul class="tprev__choices">
                        <?php foreach ((array) ($item['data']['items'] ?? array()) as $entry) { ?>
                        <li><i class="fa-regular fa-square" aria-hidden="true"></i> <?php echo htmlspecialchars((string) $entry, ENT_QUOTES, 'UTF-8'); ?></li>
                        <?php } ?>
                    </ul>
                    <?php } elseif (($item['exercise_type'] ?? '') === 'sorting') { ?>
                    <p class="tprev__meta">Categories: <?php echo htmlspecialchars(implode(', ', array_map('strval', (array) ($item['data']['categories'] ?? array()))), ENT_QUOTES, 'UTF-8'); ?></p>
                    <table class="data">
                        <thead>
                            <tr>
                                <th scope="col">Card</th>
                                <th scope="col">Answer</th>
                                <th scope="col">Explanation</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ((array) ($item['data']['cards'] ?? array()) as $card) { ?>
                            <tr>
                                <td><?php echo htmlspecialchars((string) ($card['text'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars((string) ($card['category'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars((string) ($card['explanation'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                            </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                    <?php } elseif (($item['exercise_type'] ?? '') === 'choose_response') { ?>
                    <blockquote class="tprev__policy"><?php echo htmlspecialchars((string) ($item['data']['scenario'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></blockquote>
                    <ul class="tprev__choices">
                        <?php foreach ((array) ($item['data']['options'] ?? array()) as $option) { ?>
                        <li class="<?php echo !empty($option['best']) ? 'is-correct' : ''; ?>"><?php if (!empty($option['best'])) { ?><i class="fa-regular fa-circle-check" aria-hidden="true"></i><span class="visually-hidden">Best response: </span><?php } else { ?><i class="fa-regular fa-circle" aria-hidden="true"></i><?php } ?> <?php echo htmlspecialchars((string) ($option['text'] ?? ''), ENT_QUOTES, 'UTF-8'); ?><?php if (!empty($option['feedback'])) { ?><span class="tprev__feedback"><?php echo htmlspecialchars((string) $option['feedback'], ENT_QUOTES, 'UTF-8'); ?></span><?php } ?></li>
                        <?php } ?>
                    </ul>
                    <?php } elseif (($item['exercise_type'] ?? '') === 'branching') { ?>
                    <?php foreach ((array) ($item['data']['nodes'] ?? array()) as $node_id => $node) { ?>
                    <div class="tprev__node">
                        <p class="tprev__prompt"><span class="badge badge--inactive">Step <?php echo htmlspecialchars((string) $node_id, ENT_QUOTES, 'UTF-8'); ?><?php echo (string) $node_id === (string) ($item['data']['start'] ?? '') ? ', First' : ''; ?></span> <?php echo htmlspecialchars((string) ($node['text'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
                        <?php if (!empty($node['end'])) { ?>
                        <p class="tprev__meta"><span class="status status--<?php echo ($node['outcome'] ?? '') === 'good' ? 'ok' : 'high'; ?>"><?php echo ($node['outcome'] ?? '') === 'good' ? 'Ends Well' : 'Ends Poorly'; ?></span></p>
                        <?php } else { ?>
                        <ul class="tprev__choices">
                            <?php foreach ((array) ($node['choices'] ?? array()) as $choice) { ?>
                            <li><i class="fa-regular fa-arrow-turn-down-right" aria-hidden="true"></i> <?php echo htmlspecialchars((string) ($choice['text'] ?? ''), ENT_QUOTES, 'UTF-8'); ?> <span class="tprev__feedback">Goes to step <?php echo htmlspecialchars((string) ($choice['next'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>. <?php echo htmlspecialchars((string) ($choice['feedback'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span></li>
                            <?php } ?>
                        </ul>
                        <?php } ?>
                    </div>
                    <?php } ?>
                    <?php } elseif (($item['exercise_type'] ?? '') === 'written') { ?>
                    <blockquote class="tprev__policy"><?php echo htmlspecialchars((string) ($item['data']['prompt'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></blockquote>
                    <?php if (!empty($item['data']['guidance'])) { ?><p class="tprev__meta"><?php echo htmlspecialchars((string) $item['data']['guidance'], ENT_QUOTES, 'UTF-8'); ?></p><?php } ?>
                    <?php if (!empty($item['data']['min_words'])) { ?><p class="tprev__meta">At least <?php echo (int) $item['data']['min_words']; ?> words.</p><?php } ?>
                    <?php } elseif (($item['exercise_type'] ?? '') === 'upload') { ?>
                    <blockquote class="tprev__policy"><?php echo htmlspecialchars((string) ($item['data']['prompt'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></blockquote>
                    <p class="tprev__meta">Accepted: <?php echo htmlspecialchars(strtoupper(implode(', ', array_map('strval', (array) ($item['data']['accept'] ?? array())))), ENT_QUOTES, 'UTF-8'); ?>, up to <?php echo (int) ($item['data']['max_mb'] ?? 0); ?> MB.</p>
                    <?php } ?>
                <?php } ?>
            </div>
        </section>
        <?php } ?>

        <?php if (count($this->content['items']) === 0) { ?>
        <p class="tiles__empty">This module has no items yet.</p>
        <?php } ?>
    </div>
</div>
