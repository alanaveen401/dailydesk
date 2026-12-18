function updateNavbar(){

    let loggedInUser = localStorage.getItem("loggedInUser");
    let loginSlot = document.querySelector(".login");

    if(!loginSlot){
        return;
    }

    if(loggedInUser){

        let user = JSON.parse(loggedInUser);

        loginSlot.innerHTML = `
            <span style="margin-right:12px;font-weight:600;">👤 ${user.username}</span>
            <a href="#" class="log" id="logoutBtn">Logout</a>
        `;

        document.getElementById("logoutBtn").addEventListener("click", function(e){
            e.preventDefault();
            localStorage.removeItem("loggedInUser");
            window.location.href = "login.html";
        });
    }
    else{
        loginSlot.innerHTML = `<a href="login.html" class="log">Login</a>`;
    }
}

function triggerDailyReminderCheck(){
    try{
        let istNow = new Date(Date.now() + (5.5 * 3600 * 1000));
        let todayKey = "dd_daily_email_" + istNow.toISOString().slice(0, 10);
        if(sessionStorage.getItem(todayKey) === "done") return;

        let lastCheck = Number(sessionStorage.getItem(todayKey + "_ts") || 0);
        if(Date.now() - lastCheck < 60 * 1000) return;
        sessionStorage.setItem(todayKey + "_ts", String(Date.now()));

        fetch("daily-email-cron.php?auto=1", { method: "GET", keepalive: true })
            .then(function(res){ return res.json(); })
            .then(function(data){
                if(data && (!data.skipped || (data.reason && data.reason.indexOf("already processed") !== -1))){
                    sessionStorage.setItem(todayKey, "done");
                }
            })
            .catch(function(){});
    }catch(e){}
}

updateNavbar();
triggerDailyReminderCheck();