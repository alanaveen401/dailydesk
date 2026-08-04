/* ============================================================
   Extera — AI Assistant Widget
   Shared across every DailyDesk page, same pattern as auth-nav.js.
   Just drop <script src="extera.js"></script> before </body>.

   IMAGE FILES (must sit in the same folder as this file):
     - extera-icon-white.png   -> the bolt/mark only, used inside the
                                   floating round button.
     - extera-wordmark.png     -> mark + "Extera" text together,
                                   used across the top of the panel
                                   when it opens.

   Chat is now wired to a real backend: extera-chat.php, which calls
   the Gemini API and gives it read-only function-calling access to
   the logged-in user's own tasks / books / diary / money data.
   Drop a free Gemini key into gemini-config.php to turn it on.

   Panel theme is monochrome black/white to match the wordmark artwork.
   ============================================================ */

function injectExteraStyles(){

    let style = document.createElement("style");
    style.innerHTML = `

        #extera-fab{
            position:fixed;
            bottom:28px;
            right:28px;
            width:58px;
            height:58px;
            border-radius:50%;
            background:#111111;
            box-shadow:0 6px 18px rgba(0,0,0,0.35);
            display:flex;
            align-items:center;
            justify-content:center;
            cursor:pointer;
            z-index:3000;
            border:none;
            transition:transform 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
        }

        #extera-fab:hover{
            background:#000000;
            transform:scale(1.07);
            box-shadow:0 8px 22px rgba(0,0,0,0.45);
        }

        #extera-fab-logo{
            width:30px;
            height:30px;
            display:flex;
            align-items:center;
            justify-content:center;
        }

        #extera-fab-logo img{
            width:100%;
            height:100%;
            object-fit:contain;
        }

        #extera-panel{
            position:fixed;
            top:0;
            right:0;
            height:100vh;
            width:25vw;
            min-width:320px;
            background:#FFFFFF;
            box-shadow:-6px 0 24px rgba(15,23,42,0.18);
            z-index:3001;
            display:flex;
            flex-direction:column;
            transform:translateX(100%);
            transition:transform 0.3s ease, width 0.3s ease;
        }

        #extera-panel.extera-open{
            transform:translateX(0%);
        }

        #extera-panel.extera-expanded{
            width:46vw;
            min-width:480px;
        }

        .extera-panel-header{
            background:#FFFFFF;
            border-bottom:1px solid #E5E7EB;
            color:#111111;
            padding:16px 18px;
            display:flex;
            align-items:center;
            justify-content:space-between;
            flex-shrink:0;
        }

        .extera-header-left{
            display:flex;
            align-items:center;
        }

        #extera-panel-logo{
            height:28px;
            display:flex;
            align-items:center;
        }

        #extera-panel-logo img{
            height:100%;
            width:auto;
            object-fit:contain;
        }

        .extera-header-actions{
            display:flex;
            align-items:center;
            gap:6px;
        }

        .extera-icon-btn{
            background:#F1F5F9;
            border:none;
            color:#111111;
            width:32px;
            height:32px;
            border-radius:8px;
            cursor:pointer;
            font-size:15px;
            display:flex;
            align-items:center;
            justify-content:center;
            transition:background 0.2s ease;
        }

        .extera-icon-btn:hover{
            background:#E2E8F0;
        }

        .extera-body{
            flex:1;
            overflow-y:auto;
            padding:18px;
            display:flex;
            flex-direction:column;
            gap:14px;
            background:#FAFAFA;
        }

        .extera-msg{
            max-width:85%;
            padding:11px 14px;
            border-radius:14px;
            font-size:14.5px;
            line-height:1.5;
        }

        .extera-msg.bot{
            background:#F1F1F1;
            color:#111111;
            align-self:flex-start;
            border:1px solid #E5E7EB;
        }

        .extera-msg.user{
            background:#111111;
            color:white;
            align-self:flex-end;
        }

        .extera-typing{
            align-self:flex-start;
            background:#F1F1F1;
            border:1px solid #E5E7EB;
            padding:11px 16px;
            border-radius:14px;
            display:flex;
            gap:4px;
        }

        .extera-typing span{
            width:6px;
            height:6px;
            border-radius:50%;
            background:#9CA3AF;
            animation:extera-bounce 1.2s infinite ease-in-out;
        }

        .extera-typing span:nth-child(2){ animation-delay:0.15s; }
        .extera-typing span:nth-child(3){ animation-delay:0.3s; }

        @keyframes extera-bounce{
            0%, 80%, 100%{ transform:translateY(0); opacity:0.5; }
            40%{ transform:translateY(-4px); opacity:1; }
        }

        .extera-input-row{
            border-top:1px solid #E5E7EB;
            padding:14px;
            display:flex;
            gap:10px;
            background:white;
            flex-shrink:0;
        }

        #extera-input{
            flex:1;
            border:1px solid #CBD5E1;
            border-radius:10px;
            padding:11px 14px;
            font-size:14.5px;
            resize:none;
            font-family:inherit;
            outline:none;
        }

        #extera-input:focus{
            border-color:#111111;
        }

        #extera-send-btn{
            background:#111111;
            color:white;
            border:none;
            border-radius:10px;
            padding:0 18px;
            cursor:pointer;
            font-size:14.5px;
            font-weight:600;
            transition:background 0.2s ease;
        }

        #extera-send-btn:hover{
            background:#000000;
        }

        @media (max-width:768px){

            #extera-panel{
                width:100vw;
                min-width:0;
            }

            #extera-panel.extera-expanded{
                width:100vw;
                min-width:0;
            }

            #extera-fab{
                bottom:20px;
                right:20px;
            }
        }
    `;

    document.head.appendChild(style);
}

function exteraBoltIcon(){

    // the bare symbol, white/transparent — used only inside the
    // round floating button.
    return `<img src="extera-icon-white.png" alt="Extera">`;
}

function exteraWordmark(){

    // mark + "Extera" text together, black/transparent — used across
    // the top of the panel once it's open.
    return `<img src="extera-wordmark.png" alt="Extera">`;
}

function getExteraGreeting(){

    let stored = localStorage.getItem("loggedInUser");
    let name = "there";

    if(stored){
        try{
            let user = JSON.parse(stored);
            if(user && user.username){
                name = user.username;
            }
        }
        catch(error){
            // keep the default name if parsing fails
        }
    }

    return `Hello ${name} 👋 I'm <strong>Extera</strong>, your assistant here on DailyDesk. `
         + `I can help you stay on top of your tasks, spending, reading list, and diary — just ask me anything.`;
}

function injectExteraMarkup(){

    let fab = document.createElement("button");
    fab.id = "extera-fab";
    fab.title = "Open Extera";
    fab.innerHTML = `<span id="extera-fab-logo">${exteraBoltIcon()}</span>`;
    document.body.appendChild(fab);

    let panel = document.createElement("div");
    panel.id = "extera-panel";
    panel.innerHTML = `
        <div class="extera-panel-header">
            <div class="extera-header-left">
                <span id="extera-panel-logo">${exteraWordmark()}</span>
            </div>
            <div class="extera-header-actions">
                <button class="extera-icon-btn" id="extera-expand-btn" title="Expand">⤢</button>
                <button class="extera-icon-btn" id="extera-close-btn" title="Close">✕</button>
            </div>
        </div>
        <div class="extera-body" id="extera-body">
            <div class="extera-msg bot">${getExteraGreeting()}</div>
        </div>
        <div class="extera-input-row">
            <input type="text" id="extera-input" placeholder="Ask Extera something...">
            <button id="extera-send-btn">Send</button>
        </div>
    `;
    document.body.appendChild(panel);

    fab.addEventListener("click", toggleExteraPanel);
    document.getElementById("extera-close-btn").addEventListener("click", toggleExteraPanel);
    document.getElementById("extera-expand-btn").addEventListener("click", toggleExteraExpand);
    document.getElementById("extera-send-btn").addEventListener("click", sendExteraMessage);

    document.getElementById("extera-input").addEventListener("keydown", function(e){
        if(e.key === "Enter"){
            sendExteraMessage();
        }
    });
}

function toggleExteraPanel(){
    document.getElementById("extera-panel").classList.toggle("extera-open");
}

function toggleExteraExpand(){
    document.getElementById("extera-panel").classList.toggle("extera-expanded");
}

let exteraHistory = [];

function sendExteraMessage(){

    let input = document.getElementById("extera-input");
    let text = input.value.trim();

    if(text === ""){
        return;
    }

    let stored = localStorage.getItem("loggedInUser");
    let user = null;

    if(stored){
        try{ user = JSON.parse(stored); } catch(error){ user = null; }
    }

    let body = document.getElementById("extera-body");

    let userBubble = document.createElement("div");
    userBubble.className = "extera-msg user";
    userBubble.textContent = text;
    body.appendChild(userBubble);

    input.value = "";
    body.scrollTop = body.scrollHeight;

    if(!user || !user.id){
        let botBubble = document.createElement("div");
        botBubble.className = "extera-msg bot";
        botBubble.textContent = "Please log in first so I can look up your tasks, books, money, and diary.";
        body.appendChild(botBubble);
        body.scrollTop = body.scrollHeight;
        return;
    }

    let typing = document.createElement("div");
    typing.className = "extera-typing";
    typing.id = "extera-typing-indicator";
    typing.innerHTML = "<span></span><span></span><span></span>";
    body.appendChild(typing);
    body.scrollTop = body.scrollHeight;

    fetch("extera-chat.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
            message: text,
            userId: user.id,
            username: user.username,
            history: exteraHistory
        })
    })
    .then(response => response.json())
    .then(result => {

        let indicator = document.getElementById("extera-typing-indicator");
        if(indicator){
            indicator.remove();
        }

        let replyText = result.success ? result.reply : "Something went wrong on my end -- please try again.";

        let botBubble = document.createElement("div");
        botBubble.className = "extera-msg bot";
        botBubble.textContent = replyText;
        body.appendChild(botBubble);
        body.scrollTop = body.scrollHeight;

        exteraHistory.push({ role: "user", text: text });
        exteraHistory.push({ role: "assistant", text: replyText });

        // keep the history window small so requests stay light
        if(exteraHistory.length > 16){
            exteraHistory = exteraHistory.slice(-16);
        }
    })
    .catch(function(){

        let indicator = document.getElementById("extera-typing-indicator");
        if(indicator){
            indicator.remove();
        }

        let botBubble = document.createElement("div");
        botBubble.className = "extera-msg bot";
        botBubble.textContent = "I couldn't reach the server just now -- please try again in a moment.";
        body.appendChild(botBubble);
        body.scrollTop = body.scrollHeight;
    });
}

injectExteraStyles();
injectExteraMarkup();