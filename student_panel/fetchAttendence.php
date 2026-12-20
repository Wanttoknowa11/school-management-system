

<?php
error_reporting(0);
require_once __DIR__ . '/../assets/security.php';
b44_require_role('student');
include('../assets/config.php');
     $response="";
       if($_SERVER['REQUEST_METHOD']=="POST"){
          

            $month = date('m');         

           $id = $_SESSION['uid'];
           $stmt = mysqli_prepare($conn, "SELECT * FROM attendence WHERE student_id = ? AND MONTH(`date`) = ?");
           mysqli_stmt_bind_param($stmt, "ss", $id, $month);
           mysqli_stmt_execute($stmt);
           $result = mysqli_stmt_get_result($stmt);
          if($result->num_rows>0){
           
            while($row = $result->fetch_assoc()){


               $status = "";
               if($row['attendence'] == "1"){
                    $status = " <td style='color:green;'>Present</td>";
               }else{
                    $status = " <td style='color:red;'>Absent</td>";
               }

                  $response .=' <tr>
                       <td>'.date("d-m-Y",strtotime($row['date']."")).'</td>
                      '.$status.'
                           </tr>';
             }
              }
              else{
                    
              }

       }
       else {
            $response="something went wrong";
       }
       echo $response;
 ?>