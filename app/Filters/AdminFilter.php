<?php
// app/Filters/AdminFilter.php
namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AdminFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        // jwtAuth already ran before this and set $request->personnelId;
        // we need clearance too, so decode again here for simplicity.
        $authHeader = $request->getHeaderLine('Authorization');
        $token = substr($authHeader, 7);
        $decoded = verify_jwt($token);

        if ($decoded === null || ($decoded['clearance_id'] ?? null) != 4) {
            return service('response')->setStatusCode(403)->setJSON([
                'status' => 'error', 'message' => 'Admin access required',
            ]);
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null) {}
}