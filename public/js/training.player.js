"use strict";

$(document).ready(function () {

    var source = document.getElementById("player_data");

    if (source === null) {
        return;
    }

    var P = JSON.parse(source.textContent);
    var items = P.items;
    var at = Math.min(Math.max(parseInt(P.start, 10) || 0, 0), Math.max(items.length - 1, 0));
    var finished = false;
    var quiz_questions = {};
    var branch_path = {};

    var $step = $("#player_step");
    var $live = $("#player_live");

    function state(index) {
        return P.states[index] || "";
    }

    function is_done(index) {
        return state(index) === "Done";
    }

    function base(index) {
        return {
            assignment_id: P.assignment_id,
            item_index: index,
            preview: P.mode === "preview" ? "1" : "0",
            module_id: P.module_id,
            program_id: P.program_id
        };
    }

    function call(action, index, extra, done) {
        var body = base(index);
        $.each(extra || {}, function (key, value) {
            body[key] = value;
        });
        ApiDataSvc.apiCall("post", action, body, function (data) {
            var obj = JSON.parse(data);
            done(obj);
        });
    }

    function announce(text) {
        $live.text("");
        window.setTimeout(function () {
            $live.text(text);
        }, 50);
    }

    function mark(index, value) {
        if (P.mode !== "preview") {
            P.states[index] = value;
        }
    }

    function after(obj) {
        if (obj && obj.completed) {
            P.mode = "readonly";
            finished = true;
            show_complete();
            return true;
        }
        return false;
    }

    function paragraphs(text) {
        var html = "";
        var blocks = String(text || "").split(/\n\s*\n/);
        $.each(blocks, function (i, block) {
            var lines = block.split("\n");
            var list = "";
            var para = [];
            $.each(lines, function (j, line) {
                var trimmed = line.trim();
                if (trimmed.indexOf("- ") === 0) {
                    if (para.length) {
                        html += "<p>" + esc(para.join(" ")) + "</p>";
                        para = [];
                    }
                    list += "<li>" + esc(trimmed.substring(2)) + "</li>";
                } else if (trimmed !== "") {
                    if (list !== "") {
                        html += "<ul>" + list + "</ul>";
                        list = "";
                    }
                    para.push(trimmed);
                }
            });
            if (para.length) {
                html += "<p>" + esc(para.join(" ")) + "</p>";
            }
            if (list !== "") {
                html += "<ul>" + list + "</ul>";
            }
        });
        return html;
    }

    function feedback_box(kind, html) {
        return '<div class="player__feedback player__feedback--' + kind + '">' + html + "</div>";
    }

    function type_label(item) {
        if (item.type === "lesson") {
            return "Lesson";
        }
        if (item.type === "quiz") {
            return "Quiz";
        }
        if (item.type === "signoff") {
            return "Policy Sign-Off";
        }
        var names = {
            checklist: "Checklist",
            sorting: "Sorting Exercise",
            choose_response: "Choose the Response",
            branching: "Scenario",
            written: "Written Response",
            upload: "File Upload"
        };
        return names[item.exercise_type] || "Exercise";
    }

    function update_chrome() {
        var total = items.length;
        var done_count = 0;
        $.each(items, function (i) {
            if (is_done(i)) {
                done_count++;
            }
        });
        $("#player_step_label").text("Step " + (at + 1) + " of " + total);
        var pct = total > 0 ? Math.round(((P.mode === "preview" ? at + 1 : done_count) / total) * 100) : 0;
        $("#player_bar").attr("aria-valuenow", pct).attr("aria-valuetext", pct + "% complete");
        $("#player_bar_fill").css("width", pct + "%");
        $("#player_back").prop("disabled", at === 0 && !finished);
        $("#player_next").html(at >= total - 1 ? 'Finish <i class="fa-regular fa-flag-checkered" aria-hidden="true"></i>' : 'Next <i class="fa-regular fa-arrow-right" aria-hidden="true"></i>');
        $("#player_nav").prop("hidden", false);
    }

    function focus_heading() {
        var heading = document.getElementById("player_heading");
        if (heading) {
            heading.focus();
        }
    }

    function header(item) {
        var badge = item.required ? "" : ' <span class="badge">Optional</span>';
        var status = is_done(at) ? ' <span class="player__done"><span class="status status--ok"></span>Done</span>' : "";
        return '<p class="player__kind">' + esc(type_label(item)) + badge + status + "</p>"
            + '<h2 class="player__title" id="player_heading" tabindex="-1">' + esc(item.title) + "</h2>";
    }

    function show(index) {
        finished = false;
        at = index;
        var item = items[at];
        var html = header(item);

        if (item.type === "lesson") {
            html += '<div class="player__body">' + paragraphs(item.body) + "</div>";
            if (P.mode === "live") {
                $.each(P.quizzes, function (q, info) {
                    if (info && info.review) {
                        info.review = $.grep(info.review, function (lesson) {
                            return parseInt(lesson.index, 10) !== index;
                        });
                    }
                });
            }
        } else if (item.type === "exercise") {
            html += render_exercise(item);
        } else if (item.type === "quiz") {
            html += '<div id="quiz_area">' + render_quiz_intro(item) + "</div>";
        } else if (item.type === "signoff") {
            html += render_signoff(item);
        }

        $step.html(html);
        $step.scrollTop(0);
        update_chrome();
        bind(item);
        focus_heading();

        if (P.mode === "live") {
            call("learn_progress", at, {}, function (obj) {
                if (obj.success) {
                    if (obj.item_state) {
                        mark(index, obj.item_state);
                    }
                    if (index === at) {
                        update_chrome();
                    }
                    after(obj);
                }
            });
        }
    }

    function readonly_note(index) {
        var outcome = P.outcomes[index];
        if (!outcome) {
            return '<p class="player__muted">Not answered.</p>';
        }
        var text = "Your result: " + esc(outcome.outcome);
        if (outcome.file_name) {
            text += " (" + esc(outcome.file_name) + ")";
        }
        return feedback_box("info", "<p>" + text + "</p>");
    }

    function submit_button(id, label) {
        if (P.mode === "readonly") {
            return "";
        }
        return '<div class="player__actions"><button type="button" class="btn btn--primary" id="' + id + '">' + esc(label) + "</button></div>";
    }

    function render_exercise(item) {
        var d = item.data || {};
        var html = "";
        var i;

        if (item.instructions) {
            html += '<div class="player__body">' + paragraphs(item.instructions) + "</div>";
        }

        if (P.mode === "readonly") {
            return html + readonly_note(at);
        }

        if (item.exercise_type === "checklist") {
            html += '<fieldset class="player__fieldset"><legend class="visually-hidden">' + esc(item.title) + "</legend>";
            for (i = 0; i < d.items.length; i++) {
                html += '<div class="player__check"><input type="checkbox" class="form-check-input" id="chk_' + i + '" value="' + i + '"' + (is_done(at) ? " checked" : "") + '><label for="chk_' + i + '">' + esc(d.items[i]) + "</label></div>";
            }
            html += "</fieldset>" + submit_button("ex_submit", "Mark Complete");
        } else if (item.exercise_type === "sorting") {
            html += '<ol class="player__cards">';
            for (i = 0; i < d.cards.length; i++) {
                html += '<li class="player__card"><p class="player__card-text" id="card_text_' + i + '">' + esc(d.cards[i].text) + "</p>"
                    + '<div class="form-group"><label for="card_' + i + '">Category</label><select class="form-control" data-style="form-control" id="card_' + i + '" aria-describedby="card_text_' + i + '"><option value="">Choose a Category</option>';
                for (var c = 0; c < d.categories.length; c++) {
                    html += '<option value="' + esc(d.categories[c]) + '">' + esc(d.categories[c]) + "</option>";
                }
                html += '</select></div><div class="player__card-result" id="card_result_' + i + '"></div></li>';
            }
            html += "</ol>" + submit_button("ex_submit", "Check Answers");
        } else if (item.exercise_type === "choose_response") {
            html += '<div class="player__scenario">' + paragraphs(d.scenario) + "</div>"
                + '<fieldset class="player__fieldset"><legend>Choose the Best Response</legend>';
            for (i = 0; i < d.options.length; i++) {
                html += '<div class="player__choice"><input type="radio" class="form-check-input" name="choose_opt" id="opt_' + i + '" value="' + i + '"><label for="opt_' + i + '">' + esc(d.options[i].text) + "</label></div>";
            }
            html += "</fieldset>" + submit_button("ex_submit", "Submit Response");
        } else if (item.exercise_type === "branching") {
            branch_path[at] = [];
            html += '<div id="branch_area">' + render_node(d.node, "") + "</div>";
        } else if (item.exercise_type === "written") {
            html += '<div class="player__body">' + paragraphs(d.prompt) + "</div>";
            if (d.guidance) {
                html += '<p class="player__muted">' + esc(d.guidance) + "</p>";
            }
            html += '<div class="form-group"><label for="written_text">Your Answer</label><textarea class="form-control player__textarea" id="written_text" rows="8" aria-describedby="written_count"></textarea>'
                + '<p class="player__muted" id="written_count">0 words. At least ' + (parseInt(d.min_words, 10) || 0) + " needed.</p></div>"
                + submit_button("ex_submit", "Submit Answer");
        } else if (item.exercise_type === "upload") {
            var types = $.map(d.accept, function (ext) {
                return "." + ext;
            }).join(",");
            html += '<div class="player__body">' + paragraphs(d.prompt) + "</div>"
                + '<div class="form-group"><label for="upload_file">Choose a File</label><input type="file" class="form-control" id="upload_file" accept="' + esc(types) + '" aria-describedby="upload_hint">'
                + '<p class="player__muted" id="upload_hint">' + esc(d.accept.join(", ").toUpperCase()) + ", up to " + (parseInt(d.max_mb, 10) || 1) + " MB.</p></div>"
                + submit_button("ex_submit", "Upload File");
        }

        if (is_done(at) && P.outcomes[at]) {
            html += feedback_box("info", "<p>Already done. Your result: " + esc(P.outcomes[at].outcome) + ". You can answer again if you like.</p>");
        }

        return html + '<div id="ex_feedback"></div>';
    }

    function render_node(node, feedback) {
        var html = "";
        if (feedback) {
            html += feedback_box("info", "<p>" + esc(feedback) + "</p>");
        }
        html += '<div class="player__scenario">' + paragraphs(node.text) + "</div>";
        if (node.end) {
            return html;
        }
        html += '<fieldset class="player__fieldset"><legend>What Do You Do?</legend><div class="player__branch">';
        for (var i = 0; i < node.choices.length; i++) {
            html += '<button type="button" class="btn btn--secondary player__branch-btn do_branch" data-choice="' + i + '">' + esc(node.choices[i].text) + "</button>";
        }
        return html + "</div></fieldset>";
    }

    function render_quiz_intro(item) {
        var info = P.quizzes[at] || {};
        var html = "";

        if (P.mode === "readonly") {
            if (info.best_score !== null && info.best_score !== undefined) {
                return feedback_box(info.passed ? "ok" : "info", "<p>Best score " + esc(info.best_score) + "% over " + esc(info.attempts) + " attempt" + (info.attempts === 1 ? "" : "s") + ".</p>");
            }
            return '<p class="player__muted">Not attempted.</p>';
        }

        if (info.passed) {
            return feedback_box("ok", "<p>You passed this quiz with " + esc(info.best_score) + "%.</p>");
        }

        if (info.exhausted) {
            return feedback_box("bad", "<p>" + esc(info.contact_message) + "</p>");
        }

        html += "<p>" + esc(item.question_count) + " questions. You need " + esc(P.passing_score) + "% to pass.";
        if (info.attempts) {
            html += " Attempts used: " + esc(info.attempts) + ". Attempts left: " + esc(info.attempts_left) + ".";
        }
        html += "</p>";

        if (info.review && info.review.length) {
            html += review_list(info.review);
            return html + submit_button("quiz_start", "Retake Quiz");
        }

        return html + submit_button("quiz_start", info.attempts ? "Retake Quiz" : "Start Quiz");
    }

    function review_list(lessons) {
        var html = '<div class="player__review"><h3 class="player__subtitle">Review These Lessons First</h3><ul class="player__review-list">';
        $.each(lessons, function (i, lesson) {
            html += '<li><button type="button" class="btn btn--ghost do_goto" data-index="' + parseInt(lesson.index, 10) + '"><i class="fa-regular fa-book-open" aria-hidden="true"></i> ' + esc(lesson.title) + "</button></li>";
        });
        return html + "</ul></div>";
    }

    function render_questions(questions) {
        var html = "";
        $.each(questions, function (n, q) {
            html += '<fieldset class="player__fieldset player__question"><legend>' + (n + 1) + ". " + esc(q.prompt) + "</legend>";
            $.each(q.choices, function (k, choice) {
                var id = "q_" + q.id + "_" + choice.id;
                html += '<div class="player__choice"><input type="radio" class="form-check-input" name="q_' + q.id + '" id="' + id + '" value="' + choice.id + '" data-question="' + q.id + '"><label for="' + id + '">' + esc(choice.text) + "</label></div>";
            });
            html += "</fieldset>";
        });
        return html + submit_button("quiz_submit", "Submit Answers");
    }

    function render_results(obj) {
        var passed = obj.passed;
        var html = feedback_box(passed ? "ok" : "bad", "<p><strong>" + (passed ? "Passed" : "Not Passed") + ".</strong> You scored " + esc(obj.score) + "% (" + esc(obj.correct_count) + " of " + esc(obj.question_count) + "). The passing score is " + esc(obj.passing_score) + "%.</p>");
        html += '<ol class="player__results">';
        $.each(obj.questions, function (i, q) {
            html += '<li class="player__result"><p class="player__result-q">' + esc(q.prompt) + "</p>"
                + '<p><span class="status ' + (q.correct ? "status--ok" : "status--critical") + '"></span>' + (q.correct ? "Correct" : "Incorrect") + ". Your answer: " + esc(q.chosen_text) + "</p>";
            if (!q.correct) {
                html += "<p>Correct answer: " + esc(q.correct_text) + "</p>";
            }
            if (q.explanation) {
                html += '<p class="player__muted">' + esc(q.explanation) + "</p>";
            }
            html += "</li>";
        });
        html += "</ol>";

        if (!passed) {
            if (obj.exhausted) {
                html += feedback_box("bad", "<p>" + esc(obj.contact_message) + "</p>");
            } else {
                if (obj.lessons && obj.lessons.length) {
                    html += review_list(obj.lessons);
                }
                html += "<p>Attempts left: " + esc(obj.attempts_left) + ".</p>" + submit_button("quiz_start", "Retake Quiz");
            }
        }
        return html;
    }

    function render_signoff(item) {
        var html = (item.policy_name ? "<p><strong>" + esc(item.policy_name) + "</strong></p>" : "") + '<div class="player__policy" tabindex="0" aria-label="Policy text">' + paragraphs(item.policy_text) + "</div>";
        var signed = P.signoffs[at];

        if (signed) {
            return html + feedback_box("ok", "<p>Signed by " + esc(signed.name) + " on " + esc(signed.date) + ".</p>");
        }

        if (P.mode === "readonly") {
            return html + '<p class="player__muted">Not signed.</p>';
        }

        return html + '<div class="row"><div class="col-md-6"><div class="form-group"><label for="sign_name">Type Your Full Name</label><input type="text" class="form-control" id="sign_name" maxlength="250" autocomplete="name"></div></div></div>'
            + '<div class="player__check"><input type="checkbox" class="form-check-input" id="sign_agree"><label for="sign_agree">I Have Read and Agree to Follow This Policy</label></div>'
            + submit_button("sign_submit", "Sign Policy") + '<div id="ex_feedback"></div>';
    }

    function bind(item) {
        var index = at;

        $step.find(".do_goto").on("click", function () {
            show(parseInt($(this).data("index"), 10));
        });

        if (item.type === "exercise") {
            bind_exercise(item, index);
        } else if (item.type === "quiz") {
            bind_quiz(item, index);
        } else if (item.type === "signoff") {
            $("#sign_submit").on("click", function () {
                var name = $("#sign_name").val().trim();
                $("#sign_name").removeClass("is-invalid");
                if (name.length < 3) {
                    $("#sign_name").addClass("is-invalid").focus();
                    toastr.error("Type your full name.");
                    return;
                }
                if (!$("#sign_agree").is(":checked")) {
                    $("#sign_agree").focus();
                    toastr.error("Tick the box to confirm you agree.");
                    return;
                }
                set_loading("#sign_submit", true);
                call("learn_signoff", index, {
                    signed_name: name,
                    agreed: "1"
                }, function (obj) {
                    set_loading("#sign_submit", false);
                    if (!obj.success) {
                        toastr.error(obj.message);
                        return;
                    }
                    mark(index, "Done");
                    if (P.mode !== "preview") {
                        P.signoffs[index] = {
                            name: name,
                            date: new Date().toLocaleDateString("en-US", {
                                month: "short",
                                day: "numeric",
                                year: "numeric"
                            })
                        };
                    }
                    if (after(obj)) {
                        return;
                    }
                    $("#sign_submit").closest(".player__actions").remove();
                    $("#ex_feedback").html(feedback_box("ok", "<p>Signed. Thank you.</p>"));
                    announce("Signed. Thank you.");
                    update_chrome();
                });
            });
        }
    }

    function exercise_response(item) {
        var d = item.data;
        if (item.exercise_type === "checklist") {
            var checked = [];
            $step.find(".player__check input:checked").each(function () {
                checked.push(parseInt($(this).val(), 10));
            });
            if (checked.length < d.items.length) {
                toastr.error("Tick every item to finish this checklist.");
                return null;
            }
            return {
                checked: checked
            };
        }
        if (item.exercise_type === "sorting") {
            var answers = {};
            var missing = -1;
            for (var i = 0; i < d.cards.length; i++) {
                var value = $("#card_" + i).val();
                if (!value && missing < 0) {
                    missing = i;
                }
                answers[i] = value;
            }
            if (missing >= 0) {
                toastr.error("Choose a category for every card.");
                $("#card_" + missing).focus();
                return null;
            }
            return {
                answers: answers
            };
        }
        if (item.exercise_type === "choose_response") {
            var picked = $step.find("input[name=choose_opt]:checked").val();
            if (picked === undefined) {
                toastr.error("Choose a response.");
                return null;
            }
            return {
                choice: parseInt(picked, 10)
            };
        }
        if (item.exercise_type === "written") {
            return {
                text: $("#written_text").val()
            };
        }
        return null;
    }

    function show_exercise_feedback(item, obj) {
        var f = obj.feedback || {};
        var text = "";
        if (item.exercise_type === "sorting") {
            $.each(f.cards || [], function (i, card) {
                $("#card_result_" + card.index).html('<p><span class="status ' + (card.correct ? "status--ok" : "status--critical") + '"></span>'
                    + (card.correct ? "Correct" : "Belongs in " + esc(card.category)) + "</p>"
                    + (card.explanation ? '<p class="player__muted">' + esc(card.explanation) + "</p>" : ""));
            });
            text = f.right + " of " + f.total + " sorted correctly.";
            $("#ex_feedback").html(feedback_box(f.right === f.total ? "ok" : "info", "<p>" + esc(text) + "</p>"));
        } else if (item.exercise_type === "choose_response") {
            text = (f.best ? "Best response. " : "Not the best response. ") + (f.feedback || "");
            $("#ex_feedback").html(feedback_box(f.best ? "ok" : "bad", "<p>" + esc(text) + "</p>" + (f.best ? "" : "<p>You can choose again.</p>")));
        } else {
            text = "Saved. Thank you.";
            $("#ex_feedback").html(feedback_box("ok", "<p>" + text + "</p>"));
        }
        announce(text);
    }

    function bind_exercise(item, index) {
        var d = item.data;

        if (item.exercise_type === "written") {
            $("#written_text").on("input", function () {
                var words = $(this).val().trim() === "" ? 0 : $(this).val().trim().split(/\s+/).length;
                $("#written_count").text(words + " word" + (words === 1 ? "" : "s") + ". At least " + (parseInt(d.min_words, 10) || 0) + " needed.");
            });
        }

        if (item.exercise_type === "branching") {
            bind_branch(index);
            return;
        }

        $("#ex_submit").on("click", function () {
            if (item.exercise_type === "upload") {
                upload(item, index);
                return;
            }
            var response = exercise_response(item);
            if (response === null) {
                return;
            }
            set_loading("#ex_submit", true);
            call("learn_exercise", index, {
                response: JSON.stringify(response)
            }, function (obj) {
                set_loading("#ex_submit", false);
                if (!obj.success) {
                    toastr.error(obj.message);
                    announce(obj.message);
                    return;
                }
                if (obj.done) {
                    mark(index, "Done");
                    if (P.mode !== "preview") {
                        P.outcomes[index] = {
                            outcome: obj.outcome,
                            file_name: ""
                        };
                    }
                }
                if (after(obj)) {
                    return;
                }
                show_exercise_feedback(item, obj);
                update_chrome();
            });
        });
    }

    function bind_branch(index) {
        $step.find(".do_branch").on("click", function () {
            var choice = parseInt($(this).data("choice"), 10);
            var path = (branch_path[index] || []).concat([choice]);
            $step.find(".do_branch").prop("disabled", true);
            call("learn_exercise", index, {
                response: JSON.stringify({
                    path: path
                })
            }, function (obj) {
                if (!obj.success) {
                    toastr.error(obj.message);
                    $step.find(".do_branch").prop("disabled", false);
                    return;
                }
                branch_path[index] = path;
                var f = obj.feedback || {};
                if (obj.done) {
                    mark(index, "Done");
                    if (P.mode !== "preview") {
                        P.outcomes[index] = {
                            outcome: obj.outcome,
                            file_name: ""
                        };
                    }
                }
                if (after(obj)) {
                    return;
                }
                var html = render_node(f.node, f.feedback);
                if (f.ended) {
                    html += feedback_box(f.good ? "ok" : "bad", "<p><strong>" + esc(obj.outcome) + ".</strong></p>")
                        + '<div class="player__actions"><button type="button" class="btn btn--secondary" id="branch_restart">Start the Scenario Again</button></div>';
                }
                $("#branch_area").html(html);
                announce((f.feedback || "") + " " + (f.ended ? obj.outcome : ""));
                $("#branch_area .player__scenario").attr("tabindex", "-1").last().focus();
                $("#branch_restart").on("click", function () {
                    branch_path[index] = [];
                    $("#branch_area").html(render_node(items[index].data.node, ""));
                    bind_branch(index);
                    $("#branch_area .do_branch").first().focus();
                });
                bind_branch(index);
                update_chrome();
            });
        });
    }

    function upload(item, index) {
        var input = document.getElementById("upload_file");
        if (!input.files || input.files.length === 0) {
            toastr.error("Choose a file to upload.");
            input.focus();
            return;
        }
        var body = new FormData();
        $.each(base(index), function (key, value) {
            body.append(key, value);
        });
        body.append("upload_file", input.files[0]);
        var csrf = document.querySelector('meta[name="csrf-token"]');
        if (csrf) {
            body.append("csrf_token", csrf.getAttribute("content"));
        }
        set_loading("#ex_submit", true);
        $.ajax({
            url: ApiDataSvc.baseUrl + "learn_upload",
            type: "POST",
            data: body,
            processData: false,
            contentType: false
        }).always(function (data, status, xhr) {
            set_loading("#ex_submit", false);
            var text = typeof data === "string" ? data : (data && data.responseText) || "";
            var obj;
            try {
                obj = JSON.parse(text);
            } catch (e) {
                toastr.error("The file could not be uploaded. Please try again.");
                return;
            }
            if (!obj.success) {
                toastr.error(obj.message);
                announce(obj.message);
                return;
            }
            mark(index, "Done");
            if (P.mode !== "preview") {
                P.outcomes[index] = {
                    outcome: "Submitted",
                    file_name: input.files[0].name
                };
            }
            if (after(obj)) {
                return;
            }
            $("#ex_feedback").html(feedback_box("ok", "<p>File received. Thank you.</p>"));
            announce("File received. Thank you.");
            update_chrome();
        });
    }

    function bind_quiz(item, index) {
        $("#quiz_start").on("click", function () {
            set_loading("#quiz_start", true);
            call("learn_quiz_start", index, {}, function (obj) {
                set_loading("#quiz_start", false);
                if (!obj.success) {
                    toastr.error(obj.message);
                    announce(obj.message);
                    return;
                }
                quiz_questions[index] = obj.questions;
                $("#quiz_area").html(render_questions(obj.questions));
                $("#quiz_area legend").first().attr("tabindex", "-1").focus();
                bind_quiz_submit(index);
            });
        });
    }

    function bind_quiz_submit(index) {
        $("#quiz_submit").on("click", function () {
            var answers = {};
            var missing = null;
            $.each(quiz_questions[index], function (n, q) {
                var picked = $("#quiz_area input[name=q_" + q.id + "]:checked").val();
                if (picked === undefined) {
                    if (missing === null) {
                        missing = q.id;
                    }
                    return;
                }
                answers[q.id] = parseInt(picked, 10);
            });
            if (missing !== null) {
                toastr.error("Answer every question.");
                $("#quiz_area input[name=q_" + missing + "]").first().focus();
                return;
            }
            set_loading("#quiz_submit", true);
            call("learn_quiz_submit", index, {
                answers: JSON.stringify(answers)
            }, function (obj) {
                set_loading("#quiz_submit", false);
                if (!obj.success) {
                    toastr.error(obj.message);
                    return;
                }
                if (P.mode !== "preview") {
                    var info = P.quizzes[index] || {};
                    info.attempts = obj.attempt_number;
                    info.attempts_left = obj.attempts_left;
                    info.passed = obj.passed;
                    info.best_score = Math.max(info.best_score || 0, obj.score);
                    info.exhausted = obj.exhausted;
                    info.contact_message = obj.contact_message;
                    info.review = obj.passed ? [] : obj.lessons;
                    P.quizzes[index] = info;
                    if (obj.passed) {
                        mark(index, "Done");
                    }
                }
                if (after(obj)) {
                    return;
                }
                $("#quiz_area").html(render_results(obj));
                $step.find(".do_goto").on("click", function () {
                    show(parseInt($(this).data("index"), 10));
                });
                bind_quiz(items[index], index);
                announce((obj.passed ? "Passed. " : "Not passed. ") + "You scored " + obj.score + " percent.");
                $("#quiz_area .player__feedback").first().attr("tabindex", "-1").focus();
                update_chrome();
            });
        });
    }

    function show_summary() {
        finished = true;
        var html = '<h2 class="player__title" id="player_heading" tabindex="-1">';
        if (P.mode === "preview") {
            html += "End of Preview</h2><p>This is the end of the module. Nothing was saved.</p>";
        } else if (P.mode === "readonly") {
            html += "Training Complete</h2><p>You completed this training" + (P.completed_on ? " on " + esc(P.completed_on) : "") + "." + (P.best_score !== null ? " Your score: " + esc(P.best_score) + "%." : "") + "</p>"
                + '<p><a class="btn btn--primary" href="/training/my">Back to My Training</a></p>';
        } else {
            var left = [];
            $.each(items, function (i, item) {
                if (item.required && !is_done(i)) {
                    left.push(i);
                }
            });
            html += "Almost There</h2><p>Finish these required steps to complete the training.</p><ul class=\"player__review-list\">";
            $.each(left, function (n, i) {
                html += '<li><button type="button" class="btn btn--ghost do_goto" data-index="' + i + '">' + esc(type_label(items[i])) + ": " + esc(items[i].title) + "</button></li>";
            });
            html += "</ul>";
        }
        $step.html(html);
        $step.find(".do_goto").on("click", function () {
            show(parseInt($(this).data("index"), 10));
        });
        $("#player_step_label").text("Summary");
        $("#player_next").prop("disabled", true);
        $("#player_back").prop("disabled", false);
        focus_heading();
    }

    function show_complete() {
        finished = true;
        P.completed_on = new Date().toLocaleDateString("en-US", {
            month: "short",
            day: "numeric",
            year: "numeric"
        });
        $step.html('<h2 class="player__title" id="player_heading" tabindex="-1">Training Complete</h2>'
            + feedback_box("ok", "<p>Well done. Every required step is finished and your results are saved.</p>")
            + '<p><a class="btn btn--primary" href="/training/my">Back to My Training</a></p>');
        $("#player_step_label").text("Complete");
        $("#player_bar").attr("aria-valuenow", 100).attr("aria-valuetext", "100% complete");
        $("#player_bar_fill").css("width", "100%");
        $("#player_next").prop("disabled", true);
        $("#player_back").prop("disabled", false);
        announce("Training complete.");
        focus_heading();
    }

    $("#player_next").on("click", function () {
        if (at >= items.length - 1) {
            show_summary();
            return;
        }
        show(at + 1);
    });

    $("#player_back").on("click", function () {
        if (finished) {
            $("#player_next").prop("disabled", false);
            show(at);
            return;
        }
        if (at > 0) {
            show(at - 1);
        }
    });

    if (items.length === 0) {
        $step.html('<p class="player__muted">This module has no steps.</p>');
        return;
    }

    show(at);
});
