/* common bottom */
footer {
    width: 100%;
    background: #222222;
    display: flex;
    justify-content: center;
    flex-shrink: 0;
}

.footer-container {
    width: 71.4286vw;
    height: 100%;
    display: flex;
    justify-content: center;
    flex-direction: column;
}

.inlineamp-language-switcher {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    align-items: center;
    gap: 0.3571vw;
    padding: 0;
    margin: 0;
}
.inlineamp-language-switcher a {
    color: #b8b8b8;
    text-decoration: none;
    font-size: 0.8929vw;
    line-height: 1;
    border: 1px solid rgba(255, 255, 255, 0.14);
    border-radius: 999px;
    padding: 0.5357vw 0.8333vw;
    transition: color .2s ease, background-color .2s ease, border-color .2s ease;
}
.inlineamp-language-switcher a:hover,
.inlineamp-language-switcher a.is-active {
    color: #DBB302;
    background: rgba(219, 179, 2, 0.08);
    border-color: rgba(219, 179, 2, 0.48);
}

.footer-bottom {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 1.1905vw;
    padding: 2.0833vw 0 1.7857vw;
}

.footer-container .footer-copyright {
    margin: 0;
}

.footer-container .footer-copyright, .footer-container .footer-copyright a{
    text-align: center;
    font-size: 0.8333vw;
    color: #8A8A8A;
    line-height: 1.6;
    text-decoration: none;
}
.footer-container .footer-copyright p {
    margin: 0;
}
.footer-container .footer-copyright p + p {
    margin-top: 0.3571vw;
}
.footer-menus>nav {
    margin-top: 2.893vw;
    margin-bottom: 0.875vw;
}
.footer-menus>nav>ul {
    display: flex;
    margin-top: 0;
    margin-bottom: 0;
    display: flex;
    justify-content: center;
}
.footer-menus>nav>ul>li {
    font-size: 1.0714vw;
    line-height: 1.0714vw;
    text-transform: uppercase;
    display: flex;
    flex-direction: column;
}
.footer-menus>nav>ul>li>a:after {
    display: flex;
    content: '';
    margin-top: 0.7798vw;
    width: 2.381vw;
    height: 0.119vw;
    background: #444444;
}
.footer-menus>nav>ul>li>a {
    color: #DBB302;
}
.footer-menus>nav a {
    text-decoration: none;
    font-size: 1.0714vw;
}
.footer-menus>nav ul, .footer-menus>nav li {
    list-style: none;
    justify-content: space-around;
    justify-content: space-evenly;
    display: flex;
    padding-left: 0;
}


.footer-menus>nav>ul>li .sub-menu {
    display: flex;
    flex-direction: column;
    text-transform: none;
}
.footer-menus>nav>ul>li ul li {
    margin-top: 1.2143vw;
    line-height: 0.9524vw;
    display: flex;
    justify-content: start;
}

.footer-container a:hover {
    color:#DBB302;
}
.footer-menus>nav>ul>li ul li:first-child {
    margin-top: 0.893vw;
}
.footer-menus>nav>ul>li ul li a{
    font-size: 0.9524vw;
    color: rgba(255,255,255,0.6);
    display: flex;
}

/* fix style for big screen */
@media only screen and (min-width: 1681px){
	.footer-container {
		width: 1200.0005px;
	}

	.footer-container .footer-copyright {
		margin: 0;
	}

	.footer-container .footer-copyright, .footer-container .footer-copyright a{
		text-align: center;
		font-size: 13.9994px;
		color: #8A8A8A;
		line-height: 1.6;
		text-decoration: none;
	}
	.footer-bottom {
		gap: 20px;
		padding: 35px 0 30px;
	}
	.inlineamp-language-switcher {
		gap: 6px;
	}
	.inlineamp-language-switcher a {
		font-size: 15px;
		padding: 9px 14px;
	}
	.footer-menus>nav {
		margin-top: 48.6024px;
		margin-bottom: 14.7px;
	}
	
	.footer-menus>nav>ul>li {
		font-size: 17.9995px;
		line-height: 17.9995px;
		text-transform: uppercase;
		display: flex;
		flex-direction: column;
	}
	.footer-menus>nav>ul>li>a:after {
		display: flex;
		content: '';
		margin-top: 13.1006px;
		width: 40.0008px;
		height: 1.9992px;
		background: #444444;
	}
	
	.footer-menus>nav a {
		text-decoration: none;
		font-size: 17.9995px;
	}

	.footer-menus>nav>ul>li ul li {
		margin-top: 20.4002px;
		line-height: 16.0003px;
		display: flex;
		justify-content: start;
	}

	.footer-menus>nav>ul>li ul li:first-child {
		margin-top: 15.0024px;
	}
	.footer-menus>nav>ul>li ul li a{
		font-size: 16.0003px;
		color: rgba(255,255,255,0.6);
		display: flex;
	}
}

@media only screen and (max-width: 640px){
    /* footer */
    .footer-container {
        width: 100%;
        padding-top: 8.1333vw;
        padding-bottom: 5.3333vw;
    }

    .footer-menus>nav>ul>li {
        font-size: 3.7333vw;
        line-height: 3.7333vw;
        margin-bottom: 13.3333vw;
        min-width: 33.4667vw;
        margin-left: 4vw;
        margin-right: 4vw
    }

    .footer-menus>nav a {
        font-size: 3.7333vw;
    }
    .footer-menus>nav>ul>li>a:after {
        margin-top: 2.8vw;
        width: 8.5467vw;
        height: 0.4267vw;
    }

    .footer-menus>nav>ul>li ul li:first-child {
        margin-top: 3.1733vw;
    }

    .footer-menus>nav>ul>li ul li {
        margin-top: 4.3067vw;
        font-size: 3.4667vw;
        line-height: 3.4667vw;
    }

    .footer-menus>nav>ul>li ul li a {
        font-size: 3.4667vw;
    }

    .footer-menus>nav>ul {
        flex-wrap: wrap;
        justify-content: space-between;
        box-sizing: border-box;
        padding: 0 8.5334vw 0 8.5334vw;
    }

    .footer-menus>nav {
        margin: 0;
    }

    .footer-container .footer-copyright, .footer-container .footer-copyright a {
        font-size: 2.9333vw;
        line-height: 1.7;
    }

    .footer-container .footer-copyright p {
        margin-top: 0;
    }

    .footer-container .footer-copyright {
        margin-top: 0;
        margin-bottom: 0;
    }
    .footer-bottom {
        width: 100%;
        gap: 4.8vw;
        padding: 0;
    }
    .inlineamp-language-switcher {
        gap: 2vw;
        width: 92vw;
        margin: 0 auto;
    }
    .inlineamp-language-switcher a {
        font-size: 3.2vw;
        padding: 2vw 3.2vw;
    }

}