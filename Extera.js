(function(){

    // ── Inject styles ──
    var style = document.createElement("style");
    style.textContent = `
        #extera-fab{
            position:fixed; bottom:24px; right:24px; z-index:9999;
            width:58px; height:58px; border-radius:50%;
            background:#111827; color:white; border:none; cursor:pointer;
            display:flex; align-items:center; justify-content:center;
            font-size:24px; font-weight:800; font-family:Georgia,'Times New Roman',serif;
            box-shadow:0 6px 20px rgba(0,0,0,0.3); transition:transform 0.2s;
        }
        #extera-fab:hover{ transform:scale(1.08); }
        #extera-fab .extera-fab-badge{
            position:absolute; top:-2px; right:-2px; width:14px; height:14px;
            background:#22C55E; border:2px solid white; border-radius:50%;
        }

        #extera-panel{
            position:fixed; bottom:96px; right:24px; z-index:9999;
            width:370px; max-width:92vw; height:520px; max-height:75vh;
            background:white; border-radius:18px; overflow:hidden;
            box-shadow:0 20px 50px rgba(0,0,0,0.25);
            display:none; flex-direction:column;
            font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;
        }
        #extera-panel.show{ display:flex; }

        #extera-header{
            background:linear-gradient(135deg,#111827,#1F2937);
            color:white; padding:16px 18px; display:flex; align-items:center;
            justify-content:space-between; flex-shrink:0;
        }
        #extera-header .eh-left{ display:flex; align-items:center; gap:10px; }
        #extera-header .eh-avatar{
            width:34px; height:34px; border-radius:50%; background:#111827;
            border:1.5px solid rgba(255,255,255,0.3);
            display:flex; align-items:center; justify-content:center;
            font-weight:800; font-family:Georgia,serif; font-size:15px;
        }
        #extera-header .eh-title{ font-weight:700; font-size:15px; }
        #extera-header .eh-sub{ font-size:11px; color:#9CA3AF; margin-top:1px; }
        #extera-close{
            background:rgba(255,255,255,0.12); border:none; color:white;
            width:28px; height:28px; border-radius:50%; cursor:pointer; font-size:14px;
        }
        #extera-close:hover{ background:rgba(255,255,255,0.25); }

        #extera-messages{
            flex:1; overflow-y:auto; padding:16px; background:#F8FAFC;
            display:flex; flex-direction:column; gap:12px;
        }

        .extera-bubble{
            max-width:80%; padding:10px 14px; border-radius:14px;
            font-size:13.5px; line-height:1.5; white-space:pre-wrap; word-wrap:break-word;
        }
        .extera-bubble.user{
            align-self:flex-end; background:#4a77d4; color:white;
            border-bottom-right-radius:4px;
        }
        .extera-bubble.bot{
            align-self:flex-start; background:white; color:#1E293B;
            border:1px solid #E2E8F0; border-bottom-left-radius:4px;
        }
        .extera-bubble.action{
            align-self:flex-start; background:#F0FDF4; color:#15803D;
            border:1px solid #BBF7D0; font-weight:600;
        }

        .extera-typing{
            align-self:flex-start; display:flex; gap:4px; padding:12px 14px;
            background:white; border:1px solid #E2E8F0; border-radius:14px; border-bottom-left-radius:4px;
        }
        .extera-typing span{
            width:6px; height:6px; border-radius:50%; background:#94A3B8;
            animation:extera-bounce 1.2s infinite ease-in-out;
        }
        .extera-typing span:nth-child(2){ animation-delay:0.15s; }
        .extera-typing span:nth-child(3){ animation-delay:0.3s; }
        @keyframes extera-bounce{ 0%,60%,100%{ transform:translateY(0); opacity:0.5; } 30%{ transform:translateY(-4px); opacity:1; } }

        #extera-input-row{
            display:flex; gap:8px; padding:12px; background:white;
            border-top:1px solid #F1F5F9; flex-shrink:0;
        }
        #extera-input{
            flex:1; border:1px solid #CBD5E1; border-radius:20px;
            padding:10px 16px; font-size:13.5px; outline:none; font-family:inherit;
        }
        #extera-input:focus{ border-color:#4a77d4; }
        #extera-send{
            background:#4a77d4; color:white; border:none; width:38px; height:38px;
            border-radius:50%; cursor:pointer; font-size:15px; flex-shrink:0;
        }
        #extera-send:hover{ background:#355FC0; }
        #extera-send:disabled{ opacity:0.5; cursor:not-allowed; }

        .extera-suggestions{ display:flex; flex-wrap:wrap; gap:6px; padding:0 16px 12px 16px; }
        .extera-suggestion-chip{
            background:white; border:1px solid #DBEAFE; color:#2563EB;
            padding:6px 12px; border-radius:16px; font-size:11.5px; cursor:pointer; font-weight:600;
        }
        .extera-suggestion-chip:hover{ background:#EFF6FF; }

        @media(max-width:480px){
            #extera-panel{ right:12px; left:12px; width:auto; bottom:88px; }
            #extera-fab{ right:16px; bottom:16px; }
        }
    `;
    document.head.appendChild(style);

    // ── Inject markup ──
    var fab = document.createElement("button");
    fab.id = "extera-fab";
    fab.title = "Chat with Extera";
    fab.innerHTML = 'E<span class="extera-fab-badge"></span>';
    document.body.appendChild(fab);

    var panel = document.createElement("div");
    panel.id = "extera-panel";
    panel.innerHTML =
        '<div id="extera-header">' +
            '<div class="eh-left">' +
                '<div class="eh-avatar">E</div>' +
                '<div><div class="eh-title">Extera</div><div class="eh-sub">Your DailyDesk assistant</div></div>' +
            '</div>' +
            '<button id="extera-close" title="Close">✕</button>' +
        '</div>' +
        '<div id="extera-messages"></div>' +
        '<div class="extera-suggestions" id="extera-suggestions"></div>' +
        '<div id="extera-input-row">' +
            '<input type="text" id="extera-input" placeholder="Ask me anything...">' +
            '<button id="extera-send" title="Send">➤</button>' +
        '</div>';
    document.body.appendChild(panel);

    // ── State ──
    var chatHistory = []; // {role:'user'|'model', text}
    var hasGreeted = false;
    var isSending = false;

    var SUGGESTIONS = [
        "How many tasks do I have pending?",
        "How many diary entries do I have?",
        "What's my current balance?",
        "Add a task to read a book"
    ];

    // sessionStorage survives closing the widget and switching between
    // DailyDesk pages, but clears automatically once the browser tab itself
    // is closed -- exactly the "gone only when the site is closed" behavior
    var SESSION_KEY = "exteraChatSession";

    function saveSession(){
        try{
            sessionStorage.setItem(SESSION_KEY, JSON.stringify({
                history: chatHistory,
                greeted: hasGreeted
            }));
        }catch(e){ /* storage full or unavailable -- fail silently, chat still works this page */ }
    }

    function loadSession(){
        try{
            var raw = sessionStorage.getItem(SESSION_KEY);
            if(!raw) return null;
            return JSON.parse(raw);
        }catch(e){ return null; }
    }

    function getLoggedInUser(){
        try{
            return JSON.parse(localStorage.getItem("loggedInUser") || "null");
        }catch(e){ return null; }
    }

    function scrollToBottom(){
        var msgs = document.getElementById("extera-messages");
        msgs.scrollTop = msgs.scrollHeight;
    }

    function addBubble(text, type){
        var msgs = document.getElementById("extera-messages");
        var bubble = document.createElement("div");
        bubble.className = "extera-bubble " + type;
        bubble.textContent = text; // textContent, never innerHTML -- avoids XSS from AI or user text
        msgs.appendChild(bubble);
        scrollToBottom();
    }

    function showTyping(){
        var msgs = document.getElementById("extera-messages");
        var typing = document.createElement("div");
        typing.className = "extera-typing";
        typing.id = "extera-typing-indicator";
        typing.innerHTML = "<span></span><span></span><span></span>";
        msgs.appendChild(typing);
        scrollToBottom();
    }

    function hideTyping(){
        var typing = document.getElementById("extera-typing-indicator");
        if(typing){ typing.remove(); }
    }

    function renderSuggestions(){
        var wrap = document.getElementById("extera-suggestions");
        wrap.innerHTML = "";
        SUGGESTIONS.forEach(function(s){
            var chip = document.createElement("button");
            chip.type = "button";
            chip.className = "extera-suggestion-chip";
            chip.textContent = s;
            chip.onclick = function(){ sendMessage(s); };
            wrap.appendChild(chip);
        });
    }

    function greetIfNeeded(){
        if(hasGreeted) return;
        hasGreeted = true;

        var user = getLoggedInUser();
        var name = user && user.username ? user.username : "there";

        addBubble(
            "Hello " + name + "! 👋 I'm Extera, your assistant here on DailyDesk. " +
            "I can tell you about your tasks, books, spending, and diary -- and I can add things for you too, " +
            "like \"add a task to read a book\" or \"log ₹200 for groceries\". Just ask!",
            "bot"
        );

        renderSuggestions();
        saveSession();
    }

    // ── Restore any conversation from earlier this browser session (survives
    // closing the widget and switching pages, clears when the tab closes) ──
    function restoreSession(){
        var saved = loadSession();
        if(!saved || !Array.isArray(saved.history) || saved.history.length === 0){
            return false;
        }

        saved.history.forEach(function(entry){
            addBubble(entry.text, entry.type || (entry.role === "user" ? "user" : "bot"));
        });

        chatHistory = saved.history;
        hasGreeted = !!saved.greeted;
        return true;
    }

    function refreshCurrentPageForAction(){
        var loaders = [
            "loadDashboard", "loadWeekStrip",
            "loadTasks", "loadWeekStreak", "loadOverallProgress",
            "loadBooks",
            "loadEntries",
            "loadData"
        ];
        loaders.forEach(function(fnName){
            if(typeof window[fnName] === "function"){
                try{ window[fnName](); }catch(e){}
            }
        });
    }

    async function sendMessage(overrideText){
        if(isSending) return;

        var input = document.getElementById("extera-input");
        var text = (overrideText !== undefined ? overrideText : input.value).trim();
        if(text === "") return;

        var user = getLoggedInUser();

        document.getElementById("extera-suggestions").innerHTML = "";
        addBubble(text, "user");
        input.value = "";
        isSending = true;
        document.getElementById("extera-send").disabled = true;
        showTyping();

        try{
            let response = await fetch("extera-assistant.php", {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({
                    userId: user && user.id ? user.id : 0,
                    message: text,
                    // strip our local "type" field before sending -- the server
                    // only needs role+text for Gemini's chat history format
                    history: chatHistory.slice(-8).map(function(h){ return { role: h.role, text: h.text }; })
                })
            });

            let rawText = await response.text();
            let result = null;
            try{
                result = JSON.parse(rawText);
            }catch(parseErr){
                result = null;
            }
            hideTyping();

            let reply;
            if(result && result.reply){
                reply = result.reply;
            }else if(!response.ok){
                reply = "Server returned HTTP " + response.status + ". Please try again.";
            }else{
                let snippet = rawText ? rawText.replace(/<[^>]*>/g, " ").trim().slice(0, 120) : "";
                reply = snippet ? ("Unexpected response from server: " + snippet) : "Sorry, something went wrong. Try again?";
            }
            let bubbleType = (result && result.actionTaken) ? "action" : "bot";

            addBubble(reply, bubbleType);

            if(result && result.actionTaken){
                refreshCurrentPageForAction();
                window.dispatchEvent(new CustomEvent("extera:action", { detail: result }));
            }

            chatHistory.push({ role: "user", text: text, type: "user" });
            chatHistory.push({ role: "model", text: reply, type: bubbleType });
            saveSession();
        }
        catch(error){
            hideTyping();
            var reason = (error && error.message) ? (" (" + error.message + ")") : "";
            addBubble("I couldn't connect just now" + reason + ". Please check your connection and try again.", "bot");
        }
        finally{
            isSending = false;
            document.getElementById("extera-send").disabled = false;
        }
    }

    // ── Wire up events ──
    // restore any prior conversation from this browser session right away,
    // so the messages are already sitting there the moment the panel opens
    var restored = restoreSession();

    fab.addEventListener("click", function(){
        panel.classList.toggle("show");
        if(panel.classList.contains("show")){
            if(!restored){
                greetIfNeeded();
            }
            document.getElementById("extera-input").focus();
        }
    });

    document.getElementById("extera-close").addEventListener("click", function(){
        panel.classList.remove("show");
    });

    document.getElementById("extera-send").addEventListener("click", function(){
        sendMessage();
    });

    document.getElementById("extera-input").addEventListener("keydown", function(e){
        if(e.key === "Enter"){
            e.preventDefault();
            sendMessage();
        }
    });

})();