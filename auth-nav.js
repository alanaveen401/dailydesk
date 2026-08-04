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
            window.location.href = "log in.html";
        });
    }
    else{
        loginSlot.innerHTML = `<a href="log in.html" class="log">Login</a>`;
    }
}

updateNavbar();