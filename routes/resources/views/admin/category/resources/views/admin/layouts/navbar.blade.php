<nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm px-4">

    <div class="container-fluid">

        <h4 class="mb-0 fw-bold">
            Admin Dashboard
        </h4>

        <ul class="navbar-nav ms-auto align-items-center">

            <li class="nav-item me-3">
                <i class="bi bi-bell fs-5"></i>
            </li>

            <li class="nav-item dropdown">

                <a class="nav-link dropdown-toggle fw-semibold"
                   href="#"
                   role="button"
                   data-bs-toggle="dropdown">

                    {{ Auth::user()->name }}

                </a>

                <ul class="dropdown-menu dropdown-menu-end">

                    <li>
                        <a class="dropdown-item" href="#">
                            Profile
                        </a>
                    </li>

                    <li><hr class="dropdown-divider"></li>

                    <li>

                        <a class="dropdown-item"
                           href="{{ route('logout') }}"
                           onclick="event.preventDefault(); document.getElementById('logout-form').submit();">

                            Logout

                        </a>

                        <form id="logout-form"
                              action="{{ route('logout') }}"
                              method="POST"
                              style="display:none;">

                            @csrf

                        </form>

                    </li>

                </ul>

            </li>

        </ul>

    </div>

</nav>